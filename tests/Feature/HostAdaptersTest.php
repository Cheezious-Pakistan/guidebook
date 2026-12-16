<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Events\GuideActivity;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Assets;
use Cheezious\Guide\Support\Installed;
use Cheezious\Guide\Support\Layout;
use Cheezious\Guide\Support\Theme;
use Cheezious\Guide\Tests\Fixtures\User;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * How the guide fits into each app on its own: who counts as an admin, where
 * activity is written, readable brand colours, its own files, the log in
 * link and the layout each reader gets.
 */
class HostAdaptersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_are_found_by_the_apps_own_rule(): void
    {
        $access = app(Access::class);

        $this->assertTrue($access->isAdmin($this->superAdmin()), 'role with is_admin');
        $this->assertFalse($access->isAdmin($this->plainUser()));
        $this->assertFalse($access->isAdmin(null));

        config(['guide.access.admin_roles' => ['Owner']]);
        $owner = $this->plainUser();
        $owner->assignRole(Role::create(['name' => 'Owner', 'guard_name' => 'web']));
        $this->assertTrue($access->isAdmin($owner), 'role named in config');

        $withMethod = fn (string $email) => (new class extends User
        {
            public function isAdmin(): bool
            {
                return $this->email === 'owner@example.test';
            }
        })->forceFill(['email' => $email]);
        $this->assertTrue($access->isAdmin($withMethod('owner@example.test')), 'User::isAdmin() is used');
        $this->assertFalse($access->isAdmin($withMethod('staff@example.test')));

        // A string rule survives config:cache, unlike a closure
        config(['guide.access.admin' => AdminRule::class.'@check']);
        $this->assertTrue($access->isAdmin(User::create(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => 'x'])));
        $this->assertFalse($access->isAdmin($this->superAdmin()));
        config(['guide.access.admin' => AdminRule::class.'::check']);
        $this->assertTrue($access->isAdmin(User::create(['name' => 'Boss 2', 'email' => 'boss@example.test2', 'password' => 'x'])));
        // An array callable from a 0.3 config still counts
        config(['guide.access.admin' => [AdminRule::class, 'check']]);
        $this->assertTrue($access->isAdmin(User::create(['name' => 'Boss 3', 'email' => 'boss@example.test3', 'password' => 'x'])));
        $this->assertFalse($access->isAdmin($this->superAdmin()));

        // Roles with a flag column of the app's choosing, or role names only
        Schema::table('roles', fn ($table) => $table->boolean('is_system')->default(false));
        Installed::forget();
        config(['guide.access.admin' => 'flag:is_system']);
        // (set directly: Eloquent remembers the columns it saw before is_system was added)
        $root = Role::create(['name' => 'Root', 'guard_name' => 'web']);
        DB::table('roles')->where('id', $root->id)->update(['is_system' => true]);
        $system = $this->plainUser();
        $system->assignRole($root->fresh());
        $this->assertTrue($access->isAdmin($system));
        $this->assertFalse($access->isAdmin($this->superAdmin()), 'is_admin no longer counts');
        config(['guide.access.admin' => 'roles', 'guide.access.admin_roles' => ['Super Admin']]);
        $flagOnly = $this->plainUser();
        $flagOnly->assignRole(Role::create(['name' => 'Flagged', 'guard_name' => 'web', 'is_admin' => true]));
        $this->assertFalse($access->isAdmin($flagOnly));
        $this->assertTrue($access->isAdmin($this->superAdmin()));
    }

    public function test_the_app_can_add_its_own_condition_and_open_reading_to_everyone(): void
    {
        $reader = $this->userWithPermissions(['view_guide', 'update_guide']);
        config(['guide.access.check' => AdminRule::class.'@moduleOn']);
        AdminRule::$off = ['update_guide'];

        $this->assertTrue(app(Access::class)->allows($reader, 'view_guide'));
        $this->assertFalse(app(Access::class)->allows($reader, 'update_guide'), 'the app switched it off');
        $this->assertTrue(app(Access::class)->allows($this->superAdmin(), 'update_guide'), 'admins always pass');

        $member = $this->plainUser();
        $this->actingAs($member)->get(route('guide.index'))->assertForbidden();
        config(['guide.access.readers' => 'members']);
        $this->actingAs($member)->get(route('guide.index'))->assertOk();
        $this->assertFalse(app(Access::class)->allows($member, 'update_guide'));
        AdminRule::$off = [];
    }

    public function test_writer_actions_go_to_an_activity_log_with_model_columns(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('guide.chapters.store'), ['title' => 'Billing'])->assertRedirect();

        $chapter = GuideChapter::where('title', 'Billing')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'guide_chapter_created',
            'model' => 'GuideChapter',
            'model_id' => $chapter->id,
            'label' => 'Billing',
            'user_id' => $admin->id,
        ]);
    }

    public function test_writer_actions_go_to_an_activity_log_with_entity_columns(): void
    {
        Schema::create('audit_trail', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
        config(['guide.activity_log.table' => 'audit_trail']);
        $chapter = GuideChapter::create(['title' => 'Billing', 'slug' => 'billing', 'is_active' => true]);
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        (new ActivityLog)->record('guide_chapter_updated', $chapter, 'changed', ['title' => 'Billing'], ['title' => 'Bills']);

        $row = DB::table('audit_trail')->first();
        $this->assertSame('GuideChapter', $row->entity_type);
        $this->assertEquals($chapter->id, $row->entity_id);
        $this->assertEquals($admin->id, $row->user_id);
        $this->assertSame(['title' => 'Bills'], json_decode($row->old_data, true));
    }

    public function test_logging_never_breaks_the_guide_and_always_tells_the_app(): void
    {
        Event::fake([GuideActivity::class]);
        $chapter = GuideChapter::create(['title' => 'Billing', 'slug' => 'billing', 'is_active' => true]);

        config(['guide.activity_log.table' => 'no_such_table']);
        (new ActivityLog)->record('guide_chapter_created', $chapter, 'added');

        config(['guide.activity_log.table' => 'activity_logs', 'guide.activity_log.driver' => 'off']);
        (new ActivityLog)->record('guide_chapter_created', $chapter, 'added');

        $this->assertDatabaseCount('activity_logs', 0);
        Event::assertDispatchedTimes(GuideActivity::class, 2);
    }

    public function test_bright_brand_colours_stay_readable(): void
    {
        $theme = app(Theme::class);

        config(['guide.theme.accent' => '#FFCA08']);
        $yellow = $theme->tokens();
        $this->assertNotSame('#FFFFFF', $yellow['--guide-on-accent']);
        $this->assertGreaterThanOrEqual(4.5, $theme->contrast($yellow['--guide-on-accent'], '#FFCA08'));
        $this->assertNotSame('#FFCA08', $yellow['--guide-accent-text']);
        $this->assertGreaterThanOrEqual(4.5, $theme->contrast($yellow['--guide-accent-text'], '#FFFFFF'));

        config(['guide.theme.accent' => '#2F6B4F']);
        $green = $theme->tokens();
        $this->assertSame('#FFFFFF', $green['--guide-on-accent']);
        $this->assertSame('#2F6B4F', $green['--guide-accent-text']);
    }

    public function test_theme_settings_cannot_break_out_of_the_stylesheet(): void
    {
        config(['guide.theme.accent' => 'red; } body { display: none', 'guide.theme.font' => 'Evil"; } body { x']);

        $css = app(Theme::class)->css();

        $this->assertStringContainsString('--guide-accent: #2F6B4F;', $css);
        $this->assertSame(1, substr_count($css, '}'));
        $this->assertStringNotContainsString('display', $css);
    }

    public function test_the_guide_serves_its_own_files_with_long_caching_only_for_the_current_version(): void
    {
        $this->get(Assets::url('reader.js'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('guide.assets', 'reader.js').'?v=old')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');

        config(['guide.theme.accent' => '#10B981']);
        $this->get(Assets::url('theme.css'))->assertOk()->assertSee('--guide-accent: #10B981;', false);

        $this->get(route('guide.assets', 'composer.json'))->assertNotFound();
        $this->get(route('guide.assets', 'manifest.json'))->assertNotFound();
        $this->get('/guide/assets/..%2Fcomposer.json')->assertNotFound();
    }

    public function test_the_log_in_link_looks_like_the_screen_and_is_left_out_when_not_needed(): void
    {
        $chapter = GuideChapter::create(['title' => 'Help', 'slug' => 'help', 'is_active' => true]);
        GuidePage::create([
            'guide_chapter_id' => $chapter->id, 'title' => 'Log in help', 'slug' => 'log-in-help', 'blocks' => [],
            'status' => GuidePage::STATUS_PUBLISHED, 'published_at' => now(), 'is_public' => true,
        ]);

        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertStringContainsString('<p class="g-login-link is-form"><a href="'.route('guide.index').'" class="auth-link">', $html);
        $this->assertMatchesRegularExpression('#</form><p class="g-login-link is-form">#', $html);
        $this->assertMatchesRegularExpression('#app-pages\.css\?v=[0-9a-f]+"></head>#', $html);

        $this->actingAs($this->plainUser())->get(route('login'))->assertDontSee('Read the guide');

        config(['guide.login_link.enabled' => false]);
        $this->app['auth']->forgetGuards();
        $this->get(route('login'))->assertDontSee('Read the guide');
    }

    public function test_the_front_page_speaks_of_the_app_by_its_own_name(): void
    {
        config(['guide.brand.name' => 'Glance']);
        $chapter = GuideChapter::create(['title' => 'Start', 'slug' => 'start', 'is_active' => true]);
        GuidePage::create([
            'guide_chapter_id' => $chapter->id, 'title' => 'Welcome', 'slug' => 'welcome', 'blocks' => [],
            'status' => GuidePage::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $reader = $this->userWithPermissions(['view_guide']);

        $this->actingAs($reader)->get(route('guide.index'))->assertOk()
            ->assertSee('Glance guide')->assertSee('How to use Glance')->assertSee('New to Glance?');

        config(['guide.home.title' => 'Help centre', 'guide.home.intro' => 'Everything about stock counts.']);
        $this->actingAs($reader)->get(route('guide.index'))->assertSee('Help centre')->assertSee('Everything about stock counts.');
    }

    public function test_each_reader_gets_the_layout_meant_for_them(): void
    {
        config(['guide.layout.rules' => [
            ['role' => 'Learner', 'view' => 'layouts.learner'],
            ['permission' => 'upload_file', 'view' => 'layouts.uploader'],
        ]]);
        $layout = app(Layout::class);
        $learner = $this->userWithPermissions(['view_guide']);
        $learner->assignRole(Role::create(['name' => 'Learner', 'guard_name' => 'web']));

        $this->assertSame('guide::public', $layout->for(null)['view']);
        $this->assertSame('layouts.learner', $layout->for($learner)['view']);
        $this->assertSame('guide::public', $layout->for($this->userWithPermissions(['upload_file']))['view'], 'a layout that does not exist: the guide\'s own');
        $this->assertSame('layouts.admin', $layout->for($this->plainUser())['view']);

        $this->actingAs($learner)->get(route('guide.index'))->assertOk()->assertSee('Learner menu');
        $this->actingAs($this->userWithPermissions(['view_guide', 'upload_file']))->get(route('guide.index'))->assertOk()
            ->assertSee('class="guide-public-top"', false)
            ->assertDontSee('guide-public-login', false);
    }

    public function test_a_component_layout_that_prints_its_slot_hosts_the_guide(): void
    {
        config(['guide.layout.view' => 'layouts.component']);

        $this->assertSame(['guide::slot', 'layouts.component'], array_values(array_intersect_key(app(Layout::class)->for($this->plainUser()), array_flip(['view', 'host']))));
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.index'))
            ->assertOk()
            ->assertSee('Component menu')
            ->assertSee('<title>Guide</title>', false)
            ->assertSee('class="guide-root"', false);

        // Titles are escaped once
        $chapter = GuideChapter::create(['title' => 'Orders', 'slug' => 'orders', 'is_active' => true]);
        GuidePage::create(['guide_chapter_id' => $chapter->id, 'title' => "Orders & what's new", 'slug' => 'new', 'blocks' => [], 'status' => GuidePage::STATUS_PUBLISHED, 'published_at' => now()]);
        $this->get(route('guide.show', ['orders', 'new']))->assertOk()->assertSee('<title>Orders &amp; what&#039;s new</title>', false);
    }
}

/** An app's own rules, given as "Class@method" strings in config/guide.php. */
class AdminRule
{
    /** @var array<int,string> */
    public static array $off = [];

    public static function check($user): bool
    {
        return str_starts_with((string) $user->email, 'boss@');
    }

    public function moduleOn($user, string $permission): bool
    {
        return ! in_array($permission, self::$off, true);
    }
}
