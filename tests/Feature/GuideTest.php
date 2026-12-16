<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideContentRenderer;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('guide.index'))->assertRedirect(route('login'));
    }

    public function test_reader_needs_the_view_guide_permission(): void
    {
        $outsider = $this->userWithPermissions(['view_folder']);

        $this->actingAs($outsider)->get(route('guide.index'))->assertForbidden();
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.index'))->assertOk()->assertSee(config('guide.brand.name').' guide');
    }

    public function test_only_published_pages_in_active_chapters_are_shown(): void
    {
        $reader = $this->userWithPermissions(['view_guide']);
        $chapter = $this->chapter('Getting started');
        $hidden = $this->chapter('Old chapter', ['is_active' => false]);

        $published = $this->page($chapter, 'Sign in');
        $draft = $this->page($chapter, 'Half written', ['status' => GuidePage::STATUS_DRAFT]);
        $inHidden = $this->page($hidden, 'Old page');

        $this->actingAs($reader)->get(route('guide.index'))
            ->assertSee('Sign in')
            ->assertDontSee('Half written')
            ->assertDontSee('Old chapter');

        $this->get(route('guide.show', [$chapter->slug, $published->slug]))->assertOk();
        $this->get(route('guide.show', [$chapter->slug, $draft->slug]))->assertNotFound();
        $this->get(route('guide.show', [$hidden->slug, $inHidden->slug]))->assertNotFound();
    }

    public function test_page_meant_for_a_permission_is_hidden_from_everyone_else(): void
    {
        $chapter = $this->chapter('Sharing folders');
        $page = $this->page($chapter, 'Share a folder', ['visible_to' => ['manage_folder_access']]);

        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.index'))->assertDontSee('Share a folder');
        $this->get(route('guide.show', [$chapter->slug, $page->slug]))->assertNotFound();

        $this->actingAs($this->userWithPermissions(['view_guide', 'manage_folder_access']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertOk()
            ->assertSee('Your role can do this.');

        $this->actingAs($this->superAdmin())->get(route('guide.show', [$chapter->slug, $page->slug]))->assertOk();
    }

    public function test_blocks_meant_for_a_permission_are_left_out_for_everyone_else(): void
    {
        $chapter = $this->chapter('Files');
        $page = $this->page($chapter, 'Folders', ['blocks' => [
            $this->text('Everyone reads this line.'),
            $this->text('Only quota managers read this line.', ['manage_folder_quota']),
        ]]);

        $this->actingAs($this->userWithPermissions(['view_guide']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertSee('Everyone reads this line.')
            ->assertDontSee('Only quota managers read this line.');

        $this->actingAs($this->userWithPermissions(['view_guide', 'manage_folder_quota']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertSee('Only quota managers read this line.');
    }

    public function test_search_finds_only_pages_the_reader_may_open_and_never_shows_hidden_text(): void
    {
        $chapter = $this->chapter('Files');
        $this->page($chapter, 'Upload a file', ['blocks' => [
            $this->text('Click Upload file to add a report.'),
            $this->text('Secret quota report for admins.', ['manage_folder_quota']),
        ]]);
        $this->page($chapter, 'Quota report', ['visible_to' => ['manage_folder_quota']]);

        $this->actingAs($this->userWithPermissions(['view_guide']))
            ->get(route('guide.search', ['q' => 'report']))
            ->assertOk()
            ->assertSee('Upload a file')
            ->assertSee('add a', false)
            ->assertDontSee('Quota report')
            ->assertDontSee('Secret quota');
    }

    public function test_content_is_escaped_and_unsafe_links_are_dropped(): void
    {
        $chapter = $this->chapter('Safety');
        $page = $this->page($chapter, '<script>alert(1)</script> page', ['blocks' => [[
            'id' => 'a1',
            'type' => 'text',
            'data' => ['doc' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => '<img src=x onerror=alert(1)>'],
                ['type' => 'text', 'text' => 'bad link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
                ['type' => 'text', 'text' => 'good link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://cheezious.com']]]],
                // Browsers open these as another site
                ['type' => 'text', 'text' => 'slash link', 'marks' => [['type' => 'link', 'attrs' => ['href' => '/\\evil.example']]]],
                ['type' => 'text', 'text' => 'tab link', 'marks' => [['type' => 'link', 'attrs' => ['href' => "/\t/evil.example"]]]],
                ['type' => 'text', 'text' => 'inside link', 'marks' => [['type' => 'link', 'attrs' => ['href' => '/files?folder=2']]]],
            ]]]]],
        ]]]);

        $this->actingAs($this->userWithPermissions(['view_guide']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x', false)
            ->assertDontSee('javascript:', false)
            ->assertDontSee('evil.example', false)
            ->assertSee('href="/files?folder=2"', false)
            ->assertSee('href="https://cheezious.com"', false);
    }

    public function test_installing_creates_the_permissions_in_their_own_module_and_lets_existing_roles_read(): void
    {
        $staff = Role::create(['name' => 'Branch Staff', 'guard_name' => 'web']);

        app(Permissions::class)->sync();
        app(Permissions::class)->grantReadingToAllRoles();

        $this->assertTrue($staff->fresh()->hasPermissionTo('view_guide'));
        $moduleId = DB::table('modules')->where('slug', 'guide_management')->value('id');
        $this->assertNotNull($moduleId);
        $this->assertSame(5, Permission::whereIn('name', Permissions::ALL)->where('module_id', $moduleId)->count());

        // The app's Roles screen shows them together, and "Who can see this" lists them
        $groups = collect(app(Permissions::class)->catalog())->pluck('module');
        $this->assertContains('Guide Management', $groups);
    }

    private function chapter(string $title, array $attributes = []): GuideChapter
    {
        return GuideChapter::create($attributes + [
            'title' => $title,
            'slug' => str($title)->slug()->value(),
            'is_active' => true,
        ]);
    }

    private function page(GuideChapter $chapter, string $title, array $attributes = []): GuidePage
    {
        $blocks = $attributes['blocks'] ?? [$this->text("About {$title}.")];

        return GuidePage::create($attributes + [
            'guide_chapter_id' => $chapter->id,
            'title' => $title,
            'slug' => str($title)->slug()->value() ?: 'page-'.uniqid(),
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
}
