<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\GuideServiceProvider;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Models\GuideSetting;
use Cheezious\Guide\Support\Settings;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * The Settings screen: admins only, values saved there override config/guide.php
 * everywhere the guide reads them, secrets stay encrypted, and pictures keep
 * working when the storage changes.
 */
class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_open_the_settings(): void
    {
        $writer = $this->userWithPermissions(['view_guide', 'create_guide', 'update_guide', 'delete_guide', 'change_guide_status']);

        $this->actingAs($writer)->get(route('guide.settings'))->assertForbidden();
        $this->actingAs($writer)->put(route('guide.settings.update', 'public'), ['public' => ['per_minute' => 60]])->assertForbidden();
        $this->actingAs($writer)->get(route('guide.manage'))->assertOk()->assertDontSee(route('guide.settings'), false);

        $this->actingAs($this->superAdmin())->get(route('guide.settings'))
            ->assertOk()
            ->assertSee('Guide settings')
            ->assertSee('All 4 guide tables are there.');
        $this->get(route('guide.manage'))->assertSee(route('guide.settings'), false);
    }

    public function test_saved_appearance_overrides_the_config_until_reset(): void
    {
        $admin = $this->superAdmin();
        $colours = ['accent' => '#ffca08', 'ink' => '#111111', 'muted' => '#6B7280', 'paper' => '#FFFFFF', 'surface' => '#FFFFFF', 'line' => '#E5E7EB', 'mark' => '#C7901E', 'danger' => '#A8382C'];

        $this->actingAs($admin)->put(route('guide.settings.update', 'appearance'), [
            'theme' => $colours + ['radius' => 12, 'font' => 'Figtree', 'font_url' => 'https://fonts.example.test/figtree.css'],
            'brand' => ['name' => 'PoshQ'],
        ])->assertRedirect(route('guide.settings').'#appearance')->assertSessionHas('guide_status', 'Appearance saved.');

        $this->get(route('guide.assets', 'theme.css'))->assertSee('--guide-accent: #FFCA08;', false)->assertSee('--guide-radius: 12px;', false);
        $this->get(route('guide.index'))->assertSee('PoshQ guide');
        // Values equal to config/guide.php (cards, highlight, danger) are not stored
        $this->assertEqualsCanonicalizing(['theme.accent', 'theme.ink', 'theme.muted', 'theme.paper', 'theme.line', 'theme.radius', 'theme.font', 'theme.font_url', 'brand.name'], GuideSetting::pluck('key')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'guide_settings_updated', 'model' => 'GuideSetting']);

        $this->put(route('guide.settings.update', 'appearance'), ['reset' => 'theme.accent'])->assertSessionHas('guide_status', 'Main colour is back to the value in config/guide.php.');
        $this->get(route('guide.assets', 'theme.css'))->assertSee('--guide-accent: #2F6B4F;', false)->assertSee('--guide-radius: 12px;', false);

        $this->put(route('guide.settings.update', 'appearance'), ['reset' => '*']);
        $this->assertSame(0, GuideSetting::count());
    }

    public function test_unsafe_values_are_refused(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put(route('guide.settings.update', 'appearance'), [
            'theme' => ['accent' => 'red;}body{', 'ink' => '#111111', 'muted' => '#6B7280', 'paper' => '#FFFFFF', 'surface' => '#FFFFFF', 'line' => '#E5E7EB', 'mark' => '#C7901E', 'danger' => '#A8382C', 'radius' => 8, 'font' => 'Evil"}', 'font_url' => 'http://insecure.test/f.css'],
            'brand' => ['logo' => 'javascript:alert(1)'],
        ])->assertRedirect(route('guide.settings').'#appearance')->assertSessionHasErrorsIn('guide', ['theme.accent', 'theme.font', 'theme.font_url', 'brand.logo']);

        $this->put(route('guide.settings.update', 'storage'), ['storage' => ['mode' => 'disk', 'disk' => 'nope'], 'media' => ['max_mb' => 8, 'max_side' => 6000]])
            ->assertSessionHasErrorsIn('guide', 'storage.disk');
        $this->put(route('guide.settings.update', 'screens'), ['screens' => [['route' => 'logout', 'on' => '1', 'label' => 'Out']]])
            ->assertSessionHasErrorsIn('guide', 'screens.0.route');
        $this->put(route('guide.settings.update', 'nowhere'))->assertNotFound();
        $this->assertSame(0, GuideSetting::count());
    }

    public function test_placement_moves_the_log_in_link_and_adds_the_help_button(): void
    {
        $chapter = GuideChapter::create(['title' => 'Help', 'slug' => 'help', 'is_active' => true]);
        GuidePage::create(['guide_chapter_id' => $chapter->id, 'title' => 'Log in', 'slug' => 'log-in', 'blocks' => [], 'status' => GuidePage::STATUS_PUBLISHED, 'published_at' => now(), 'is_public' => true]);
        Route::middleware(['web', 'auth'])->get('/home', fn () => '<html><head></head><body><main>Home</main></body></html>')->name('home');
        Route::middleware(['web', 'auth'])->get('/player', fn () => '<html><head></head><body>Player</body></html>')->name('player');
        Route::middleware('web')->get('/board', fn () => '<html><head></head><body>Board</body></html>')->name('board');
        $admin = $this->superAdmin();
        $reader = $this->userWithPermissions(['view_guide']);

        $this->actingAs($reader)->get('/home')->assertDontSee('data-guide-help', false);

        $this->actingAs($admin)->put(route('guide.settings.update', 'placement'), [
            'login_link' => ['enabled' => '1', 'text' => 'Stuck? See the guide', 'position' => 'top'],
            'help_button' => ['enabled' => '1', 'text' => 'Need help', 'position' => 'bottom-left'],
        ])->assertSessionHas('guide_status');

        config(['guide.help_button.except' => ['player']]);
        $this->actingAs($reader)->get('/home')->assertSee('g-help-button is-bottom-left', false)->assertSee('Need help')->assertSee('app-pages.css', false);
        $this->actingAs($reader)->get('/player')->assertDontSee('data-guide-help', false);
        $this->actingAs($reader)->get('/board')->assertDontSee('data-guide-help', false);
        $this->actingAs($reader)->get('/home', ['X-Livewire' => 'true'])->assertDontSee('data-guide-help', false);
        $this->actingAs($this->plainUser())->get('/home')->assertDontSee('data-guide-help', false);
        $this->actingAs($reader)->get(route('guide.index'))->assertDontSee('data-guide-help', false);

        $this->app['auth']->forgetGuards();
        $html = $this->get(route('login'))->getContent();
        $this->assertMatchesRegularExpression('#<body>\s*<p class="g-login-link is-top"><a href="[^"]+" class="auth-link">Stuck\? See the guide</a></p>#', $html);
    }

    public function test_roles_are_given_guide_permissions_and_layout_rules_are_checked(): void
    {
        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $staff->givePermissionTo('view_guide');
        $editors = Role::create(['name' => 'Editors', 'guard_name' => 'web']);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put(route('guide.settings.update', 'access'), [
            'roles' => [$staff->id => [], $editors->id => ['view_guide', 'update_guide', 'not_a_guide_permission']],
        ])->assertSessionHasErrorsIn('guide', 'roles.'.$editors->id.'.2');

        $this->put(route('guide.settings.update', 'access'), [
            'roles' => [$editors->id => ['view_guide', 'update_guide']],
            'rules' => [['by' => 'role', 'value' => 'Staff', 'view' => 'layouts.admin']],
        ])->assertSessionHas('guide_status');

        $this->assertFalse($staff->fresh()->hasPermissionTo('view_guide'));
        $this->assertSame(['view_guide', 'update_guide'], $editors->fresh()->permissions->pluck('name')->all());
        $this->assertFalse(Role::findByName('Super Admin')->permissions()->exists(), 'admin roles are left alone');
        $this->assertSame([['role' => 'Staff', 'view' => 'layouts.admin']], app(Settings::class)->get('layout.rules'));
        $this->assertStringContainsString('permissions of Staff', DB::table('activity_logs')->latest('id')->value('message'));

        $this->put(route('guide.settings.update', 'access'), ['rules' => [['by' => 'role', 'value' => 'Nobody', 'view' => 'layouts.admin']]])
            ->assertSessionHasErrorsIn('guide', 'rules.0.value');
        $this->put(route('guide.settings.update', 'access'), ['rules' => [['by' => 'role', 'value' => 'Staff', 'view' => 'layouts.secret']]])
            ->assertSessionHasErrorsIn('guide', 'rules.0.view');
    }

    public function test_a_separate_bucket_keeps_its_keys_encrypted_and_pictures_follow_their_disk(): void
    {
        Storage::fake('local');
        Storage::fake('archive');
        config(['filesystems.disks.archive' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/archive')]]);
        $admin = $this->superAdmin();
        $old = $this->actingAs($admin)->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('old.png', 40, 30)])->assertCreated()->json('key');

        // Saving tries the storage first: an unreachable bucket is refused and nothing is saved
        $this->put(route('guide.settings.update', 'storage'), [
            'storage' => ['mode' => 'custom', 'custom' => ['endpoint' => 'http://127.0.0.1:1', 'region' => 'us-east-1', 'bucket' => 'guide-pics', 'key' => 'AKIATEST', 'secret' => 'super-secret-value', 'path_style' => '1']],
            'media' => ['max_mb' => 8, 'max_side' => 6000],
        ])->assertSessionHasErrorsIn('guide', 'storage');
        $this->assertSame(0, GuideSetting::count());

        // A disk the app has
        $this->put(route('guide.settings.update', 'storage'), ['storage' => ['mode' => 'disk', 'disk' => 'archive'], 'media' => ['max_mb' => 2, 'max_side' => 4000]])
            ->assertSessionHas('guide_status');
        $new = $this->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('new.png', 40, 30)])->assertCreated()->json('key');

        $this->assertSame(['local', 'archive'], GuideMedia::orderBy('id')->pluck('disk')->all());
        Storage::disk('archive')->assertExists(GuideMedia::where('key', $new)->value('path'));
        $this->get(route('guide.media', $old))->assertOk();
        $this->get(route('guide.media', $new))->assertOk();
        $this->assertSame(2048, config('guide.media.max_kb'));

        // Secrets: stored encrypted, never in the page
        app(Settings::class)->put(['storage.custom.bucket' => 'guide-pics', 'storage.custom.key' => 'AKIATEST', 'storage.custom.secret' => 'super-secret-value']);
        $row = GuideSetting::where('key', 'storage.custom.secret')->first();
        $this->assertTrue($row->encrypted);
        $this->assertStringNotContainsString('super-secret-value', $row->value);
        $this->get(route('guide.settings'))->assertOk()->assertDontSee('super-secret-value')->assertDontSee('AKIATEST')->assertSee('Saved. Leave empty to keep it.');
        // Never in the config, so a cached config file can never hold it
        $this->assertNull(config('filesystems.disks.'.Settings::CUSTOM_DISK));
        $this->assertStringNotContainsString('super-secret-value', json_encode(config()->all()));
        $this->assertSame('super-secret-value', app(Settings::class)->customDisk()['secret']);
    }

    public function test_the_storage_test_reports_without_saving(): void
    {
        Storage::fake('local');

        $this->actingAs($this->superAdmin())->postJson(route('guide.settings.storage-test'), ['storage' => ['mode' => 'app']])
            ->assertOk()->assertJson(['ok' => true]);
        $this->postJson(route('guide.settings.storage-test'), ['storage' => ['mode' => 'custom', 'custom' => ['bucket' => 'b-1']]])
            ->assertOk()->assertJson(['ok' => false, 'message' => 'Enter the access key and the secret key.']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, GuideSetting::count());
    }

    public function test_history_settings_drive_the_cleanup(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('a.png', 10, 10)])->assertCreated();
        GuideMedia::query()->update(['created_at' => now()->subDays(3)]);

        $this->put(route('guide.settings.update', 'history'), ['revisions_kept' => 5, 'prune_after_days' => 7, 'prune_media' => '1'])->assertSessionHas('guide_status');
        $this->post(route('guide.settings.cleanup'))->assertSessionHas('guide_status', 'No unused pictures to delete.');
        $this->assertSame(1, GuideMedia::count());

        $this->put(route('guide.settings.update', 'history'), ['revisions_kept' => 5, 'prune_after_days' => 2, 'prune_media' => '1']);
        $this->post(route('guide.settings.cleanup'))->assertSessionHas('guide_status', '1 unused picture deleted.');
        $this->assertSame(0, GuideMedia::count());
        $this->assertSame(5, app(Settings::class)->get('revisions_kept'));
    }

    public function test_options_added_in_later_versions_fill_an_older_published_config(): void
    {
        $merged = GuideServiceProvider::withDefaults(
            ['login_link' => ['enabled' => true, 'position' => 'form'], 'media' => ['mimes' => ['png', 'jpg', 'gif']], 'screens' => []],
            ['login_link' => ['enabled' => false], 'media' => ['mimes' => ['png']], 'screens' => ['dashboard' => 'Dashboard']],
        );

        $this->assertSame(['login_link' => ['enabled' => false, 'position' => 'form'], 'media' => ['mimes' => ['png']], 'screens' => ['dashboard' => 'Dashboard']], $merged);
    }
}
