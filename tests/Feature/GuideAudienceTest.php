<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Http\Middleware\FollowAppGates;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideContentRenderer;
use Cheezious\Guide\Support\Health;
use Cheezious\Guide\Tests\Fixtures\EnsurePasswordChanged;
use Cheezious\Guide\Tests\Fixtures\User;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Who can read what: public pages for visitors, parts for logged-in people,
 * parts for roles, and how much history and how many pictures are kept.
 */
class GuideAudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_read_public_pages_but_not_the_parts_kept_for_logged_in_people(): void
    {
        $chapter = $this->chapter('Help');
        $public = $this->page($chapter, 'Log in help', ['is_public' => true, 'blocks' => [
            $this->text('Open to all.'),
            $this->text('Members only.', ['@members']),
            $this->text('Uploaders only.', ['upload_file']),
        ]]);
        $this->page($chapter, 'Internal steps', ['blocks' => [$this->text('Staff steps.')]]);

        $this->get(route('guide.show', [$chapter->slug, $public->slug]))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Open to all.')
            ->assertSee(route('login'), false)
            ->assertDontSee('Members only.')
            ->assertDontSee('Uploaders only.');
        $this->get(route('guide.show', [$chapter->slug, 'internal-steps']))->assertRedirect(route('login'));
        $this->get(route('guide.show', [$chapter->slug, 'no-such-page']))->assertRedirect(route('login'));
        $this->get(route('guide.index'))->assertOk()->assertSee('Log in help')->assertDontSee('Internal steps');
        $this->get(route('guide.search', ['q' => 'steps']))->assertOk()->assertDontSee('Internal steps');
        $this->get(route('guide.search', ['q' => 'open to']))->assertOk()->assertSee('Log in help');

        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.show', [$chapter->slug, $public->slug]))
            ->assertOk()
            ->assertSee('Members only.')
            ->assertDontSee('Uploaders only.');

        $outsider = $this->plainUser();
        $this->actingAs($outsider)->get(route('guide.show', [$chapter->slug, $public->slug]))->assertOk()->assertSee('Members only.');
        $this->actingAs($outsider)->get(route('guide.show', [$chapter->slug, 'internal-steps']))->assertForbidden();
    }

    public function test_the_log_in_screen_links_to_the_guide_only_when_a_page_is_public(): void
    {
        $page = $this->page($this->chapter('Help'), 'Log in help');

        $this->get(route('login'))->assertOk()->assertDontSee('Read the guide');

        $page->update(['is_public' => true]);
        $this->get(route('login'))->assertOk()->assertSee('Read the guide')->assertSee(route('guide.index'), false);
    }

    public function test_a_page_becomes_public_only_when_it_is_published(): void
    {
        $chapter = $this->chapter('Help');
        $page = $this->page($chapter, 'Reset a password', ['visible_to' => ['view_user']]);
        $editor = $this->userWithPermissions(['view_guide', 'update_guide', 'change_guide_status']);

        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), [
            'title' => 'Reset a password', 'summary' => null, 'visible_to' => ['view_user'], 'is_public' => true, 'blocks' => [$this->text('Ask your administrator.')],
        ])->assertOk()->assertJsonPath('unpublished', true);
        $this->assertNull($page->fresh()->draft['visible_to']);

        auth()->logout();
        $this->get(route('guide.show', [$chapter->slug, $page->slug]))->assertRedirect(route('login'));

        $this->actingAs($editor)->postJson(route('guide.pages.publish', $page))->assertOk();
        auth()->logout();
        $this->get(route('guide.show', [$chapter->slug, $page->slug]))->assertOk()->assertSee('Ask your administrator.');
        $this->assertTrue($page->revisions()->first()->is_public);
    }

    public function test_visitors_only_get_pictures_from_the_public_parts_of_public_pages(): void
    {
        Storage::fake();
        [$shown, $internal, $membersOnly] = [$this->picture('shown'), $this->picture('internal'), $this->picture('members')];
        $chapter = $this->chapter('Help');
        $this->page($chapter, 'Public page', ['is_public' => true, 'blocks' => [
            $this->image($shown->key),
            $this->image($membersOnly->key, ['@members']),
        ]]);
        $this->page($chapter, 'Internal page', ['blocks' => [$this->image($internal->key)]]);

        $this->get(route('guide.media', $shown->key))->assertOk();
        $this->get(route('guide.media', $internal->key))->assertNotFound();
        $this->get(route('guide.media', $membersOnly->key))->assertNotFound();
        $this->actingAs($this->plainUser())->get(route('guide.media', $internal->key))->assertForbidden();
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.media', $internal->key))->assertOk();
    }

    public function test_turning_public_pages_off_keeps_visitors_out(): void
    {
        Storage::fake();
        config(['guide.public.enabled' => false]);
        $shown = $this->picture('shown');
        $chapter = $this->chapter('Help');
        $page = $this->page($chapter, 'Log in help', ['is_public' => true, 'blocks' => [$this->image($shown->key)]]);

        $this->get(route('guide.show', [$chapter->slug, $page->slug]))->assertRedirect(route('login'));
        $this->get(route('guide.index'))->assertRedirect(route('login'));
        $this->get(route('guide.media', $shown->key))->assertNotFound();
        $this->get(route('login'))->assertDontSee('Read the guide');
        $this->actingAs($this->plainUser())->get(route('guide.show', [$chapter->slug, $page->slug]))->assertForbidden();
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.show', [$chapter->slug, $page->slug]))->assertOk();
    }

    public function test_parts_can_be_meant_for_roles(): void
    {
        $branch = Role::create(['name' => 'Branch staff', 'guard_name' => 'web']);
        $chapter = $this->chapter('Files');
        $page = $this->page($chapter, 'Upload', ['blocks' => [$this->text('For branch staff.', ['role:'.$branch->id])]]);

        $member = $this->userWithPermissions(['view_guide']);
        $member->assignRole($branch);
        $this->actingAs($member)->get(route('guide.show', [$chapter->slug, $page->slug]))->assertSee('For branch staff.');
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.show', [$chapter->slug, $page->slug]))->assertDontSee('For branch staff.');

        $editor = $this->userWithPermissions(['view_guide', 'update_guide']);
        $draft = fn (array $readers) => ['title' => 'Upload', 'summary' => null, 'visible_to' => null, 'blocks' => [$this->text('For branch staff.', $readers)]];
        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), $draft(['role:999999']))->assertStatus(422);
        $this->putJson(route('guide.pages.draft', $page), $draft(['role:x']))->assertStatus(422);
        $this->putJson(route('guide.pages.draft', $page), $draft(['role:'.$branch->id, '@members']))->assertOk();
        $this->get(route('guide.pages.preview', [$page, 'role' => $branch->id]))->assertOk()->assertSee('For branch staff.');
        $this->get(route('guide.pages.preview', [$page, 'role' => 'visitor']))->assertOk()->assertDontSee('For branch staff.');
    }

    public function test_only_the_latest_published_versions_are_kept(): void
    {
        config(['guide.revisions_kept' => 2]);
        $page = $this->page($this->chapter('Files'), 'Upload');
        $editor = $this->userWithPermissions(['view_guide', 'update_guide', 'change_guide_status']);

        foreach (['One.', 'Two.', 'Three.'] as $text) {
            $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), ['title' => 'Upload', 'summary' => null, 'visible_to' => null, 'blocks' => [$this->text($text)]])->assertOk();
            $this->postJson(route('guide.pages.publish', $page))->assertOk();
        }

        $kept = $page->revisions()->get()->map(fn ($revision) => data_get($revision->blocks, '0.data.doc.content.0.content.0.text'))->all();
        $this->assertSame(['Three.', 'Two.'], $kept);
    }

    public function test_publishing_the_same_content_again_leaves_no_unpublished_changes(): void
    {
        $page = $this->page($this->chapter('Files'), 'Upload', ['blocks' => [$this->text('Same.')]]);
        $editor = $this->userWithPermissions(['view_guide', 'update_guide']);
        $draft = fn (string $text) => ['title' => 'Upload', 'summary' => null, 'visible_to' => null, 'blocks' => [$this->text($text)]];

        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), $draft('Changed.'))->assertOk()->assertJsonPath('unpublished', true);
        $this->putJson(route('guide.pages.draft', $page), $draft('Same.'))->assertOk()->assertJsonPath('unpublished', false);
        $this->assertNull($page->fresh()->draft);
    }

    public function test_pictures_no_page_uses_are_deleted_after_a_day(): void
    {
        Storage::fake();
        $published = $this->picture('published', now()->subDays(3));
        $inDraft = $this->picture('draft', now()->subDays(3));
        $inVersion = $this->picture('version', now()->subDays(3));
        $unused = $this->picture('unused', now()->subDays(3));
        $justUploaded = $this->picture('new');

        $page = $this->page($this->chapter('Files'), 'Upload', ['blocks' => [$this->image($published->key)]]);
        $page->update(['draft' => ['title' => 'Upload', 'summary' => null, 'visible_to' => null, 'blocks' => [$this->image($inDraft->key)]]]);
        $page->revisions()->create(['title' => 'Upload', 'blocks' => [$this->image($inVersion->key)]]);

        $this->artisan('guide:prune-media', ['--dry-run' => true])->expectsOutputToContain('1 unused')->assertSuccessful();
        $this->assertTrue(GuideMedia::whereKey($unused->id)->exists());

        $this->artisan('guide:prune-media')->assertSuccessful();

        $this->assertFalse(GuideMedia::whereKey($unused->id)->exists());
        Storage::assertMissing($unused->path);
        foreach ([$published, $inDraft, $inVersion, $justUploaded] as $kept) {
            $this->assertTrue(GuideMedia::whereKey($kept->id)->exists());
            Storage::assertExists($kept->path);
        }
    }

    public function test_logged_in_people_pass_the_apps_own_checks_first(): void
    {
        $chapter = $this->chapter('Start');
        $public = $this->page($chapter, 'Log in help', ['is_public' => true]);
        $mustChange = User::create(['name' => 'Must change '.uniqid(), 'email' => uniqid().'@example.test', 'password' => 'x']);
        $mustChange->givePermissionTo(['view_guide', 'create_guide']);

        // Visitors on public pages are not asked
        $this->get(route('guide.show', [$chapter->slug, $public->slug]))->assertOk();

        $this->actingAs($mustChange)->get(route('guide.index'))->assertRedirect('/profile');
        $this->actingAs($mustChange)->get(route('guide.manage'))->assertRedirect('/profile');
        // Permissions and rate limits on the home route are not copied (this reader lacks view_user)
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.index'))->assertOk();
        $checks = collect(app(Health::class)->checks(false));
        $this->assertStringContainsString('EnsurePasswordChanged', $checks->firstWhere('key', 'gates')['detail']);
        $this->assertSame('warn', $checks->firstWhere('key', 'address')['status']);
        $this->assertStringContainsString('/guide/old-help', $checks->firstWhere('key', 'address')['detail']);

        config(['guide.app_gates' => []]);
        FollowAppGates::forget();
        $this->actingAs($mustChange)->get(route('guide.index'))->assertOk();

        Route::aliasMiddleware('password.changed', EnsurePasswordChanged::class);
        config(['guide.app_gates' => ['password.changed']]);
        FollowAppGates::forget();
        $this->actingAs($mustChange)->get(route('guide.index'))->assertRedirect('/profile');
    }

    public function test_readers_see_the_menu_item_once_a_page_is_published(): void
    {
        $menu = fn () => trim(Blade::render("@guidecan('view_guide') Guide @endguidecan"));
        $chapter = $this->chapter('Start');
        $this->page($chapter, 'Draft', ['status' => GuidePage::STATUS_DRAFT, 'published_at' => null]);

        $this->actingAs($this->userWithPermissions(['view_guide']));
        $this->assertSame('', $menu(), 'nothing to read yet');
        $this->actingAs($this->userWithPermissions(['view_guide', 'create_guide']));
        $this->assertSame('Guide', $menu(), 'writers see it to start writing');

        $this->page($chapter, 'Welcome');
        $this->app->instance('request', Request::create('/dashboard'));
        $this->actingAs($this->userWithPermissions(['view_guide']));
        $this->assertSame('Guide', $menu());
    }

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        Route::middleware(['web', 'auth', EnsurePasswordChanged::class, 'throttle:60,1', 'can:view_user'])
            ->get('/dashboard', fn () => 'Dashboard')->name('dashboard');
        // An app page that clashes with the guide's address
        Route::get('/guide/old-help', fn () => 'Old help')->name('help.old');
    }

    private function chapter(string $title): GuideChapter
    {
        return GuideChapter::create(['title' => $title, 'slug' => Str::slug($title), 'is_active' => true]);
    }

    private function page(GuideChapter $chapter, string $title, array $attributes = []): GuidePage
    {
        $blocks = $attributes['blocks'] ?? [$this->text("About {$title}.")];

        return GuidePage::create($attributes + [
            'guide_chapter_id' => $chapter->id,
            'title' => $title,
            'slug' => Str::slug($title),
            'blocks' => $blocks,
            'search_text' => app(GuideContentRenderer::class)->plainText($blocks),
            'status' => GuidePage::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    private function text(string $text, ?array $visibleTo = null): array
    {
        return [
            'id' => substr(md5($text), 0, 8),
            'type' => 'text',
            'visible_to' => $visibleTo,
            'data' => ['doc' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]],
        ];
    }

    private function image(string $key, ?array $visibleTo = null): array
    {
        return ['id' => substr(md5($key), 0, 8), 'type' => 'image', 'visible_to' => $visibleTo, 'data' => ['media' => $key, 'alt' => '', 'caption' => '', 'markers' => []]];
    }

    private function picture(string $name, $createdAt = null): GuideMedia
    {
        Storage::put("guide/{$name}.png", 'picture');

        $media = GuideMedia::create([
            'key' => strtolower((string) Str::ulid()),
            'path' => "guide/{$name}.png",
            'original_name' => "{$name}.png",
            'mime_type' => 'image/png',
            'size' => 7,
            'width' => 1,
            'height' => 1,
        ]);

        if ($createdAt) {
            $media->forceFill(['created_at' => $createdAt])->save();
        }

        return $media;
    }
}
