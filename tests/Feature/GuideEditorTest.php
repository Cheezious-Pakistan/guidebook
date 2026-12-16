<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Http\Requests\GuideMediaRequest;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Tests\Fixtures\User;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

class GuideEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploads_lose_camera_details_but_keep_their_orientation(): void
    {
        Storage::fake();
        $this->actingAs($this->editor());

        // A phone photo: EXIF with the orientation and a place, and a comment
        $jpeg = (string) file_get_contents(__DIR__.'/../Fixtures/photo.jpg');
        $tiff = "MM\x00\x2A".pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', 6, 0).pack('N', 0).'GPS 31.5204N 74.3587E secret place';
        $exif = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;
        $comment = "\xFF\xFE".pack('n', 17).'Camera of Ahmed';
        $photo = "\xFF\xD8".$exif.$comment.substr($jpeg, 2);

        $key = $this->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->createWithContent('photo.jpg', $photo)])->assertCreated()->json('key');
        $stored = Storage::get(GuideMedia::where('key', $key)->value('path'));

        $this->assertStringNotContainsString('secret place', $stored);
        $this->assertStringNotContainsString('Camera of Ahmed', $stored);
        $this->assertSame([30, 20], array_slice((array) getimagesizefromstring($stored), 0, 2), 'still a picture');
        if (function_exists('exif_read_data')) {
            $this->assertSame(6, exif_read_data('data://image/jpeg;base64,'.base64_encode($stored))['Orientation'] ?? null);
        }

        // A PNG with a text chunk
        ob_start();
        imagepng(imagecreatetruecolor(30, 20));
        $png = (string) ob_get_clean();
        $text = "Author\0Ahmed Khan";
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $png = substr($png, 0, -12).$chunk.substr($png, -12);

        $key = $this->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->createWithContent('screen.png', $png)])->assertCreated()->json('key');
        $stored = Storage::get(GuideMedia::where('key', $key)->value('path'));
        $this->assertStringNotContainsString('Ahmed Khan', $stored);
        $this->assertNotFalse(imagecreatefromstring($stored), 'still a picture');
        $this->assertSame(strlen($stored), GuideMedia::where('key', $key)->value('size'));
    }

    public function test_readers_learn_nothing_from_the_writing_screens(): void
    {
        $chapter = GuideChapter::create(['title' => 'One', 'slug' => 'one']);
        $reader = $this->userWithPermissions(['view_guide']);

        // The same answer whether the chapter exists or not, and before any input is checked
        $this->actingAs($reader)->putJson(route('guide.chapters.update', $chapter), [])->assertForbidden();
        $this->actingAs($reader)->putJson(route('guide.chapters.update', 999999), [])->assertForbidden();
        $this->actingAs($reader)->postJson(route('guide.pages.store'), ['guide_chapter_id' => 999999])->assertForbidden();
    }

    public function test_the_manager_needs_an_editing_permission(): void
    {
        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.manage'))->assertForbidden();
        $this->actingAs($this->editor())->get(route('guide.manage'))->assertOk()->assertSee('Guide manager');
    }

    public function test_the_editor_opens_with_roles_to_preview_and_admins_may_publish(): void
    {
        [, $page] = $this->publishedPage('Text.');
        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web']);

        $html = $this->actingAs($this->superAdmin())->get(route('guide.pages.edit', $page))
            ->assertOk()
            ->assertSee(route('guide.pages.preview', [$page, 'role' => $staff->id]), false)
            ->getContent();
        preg_match('#<script type="application/json" id="guideEditorState">(.*?)</script>#s', $html, $m);
        $state = json_decode($m[1], true);

        $this->assertTrue($state['can']['publish']);
        $this->assertContains(['token' => 'role:'.$staff->id, 'name' => 'Staff'], $state['roles']);

        $writer = $this->userWithPermissions(['view_guide', 'update_guide']);
        $html = $this->actingAs($writer)->get(route('guide.pages.edit', $page))->assertOk()->getContent();
        preg_match('#<script type="application/json" id="guideEditorState">(.*?)</script>#s', $html, $m);
        $this->assertFalse(json_decode($m[1], true)['can']['publish']);
    }

    public function test_a_new_page_starts_as_a_draft_readers_cannot_see(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('guide.chapters.store'), ['title' => 'Getting started'])->assertRedirect(route('guide.manage'));
        $chapter = GuideChapter::firstOrFail();

        $response = $this->post(route('guide.pages.store'), ['guide_chapter_id' => $chapter->id, 'title' => 'Sign in']);
        $page = GuidePage::firstOrFail();
        $response->assertRedirect(route('guide.pages.edit', $page));

        $this->assertSame(GuidePage::STATUS_DRAFT, $page->status);
        $this->actingAs($this->userWithPermissions(['view_guide']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertNotFound();
    }

    public function test_draft_changes_stay_hidden_until_published_and_each_publish_is_kept(): void
    {
        [$chapter, $page] = $this->publishedPage('Old wording.');
        $reader = $this->userWithPermissions(['view_guide']);

        $this->actingAs($this->editor())
            ->putJson(route('guide.pages.draft', $page), $this->draft('Upload a file', [
                ['type' => 'text', 'text' => 'Click Upload file. '],
                ['type' => 'text', 'text' => 'Big files', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => ' take longer.'],
            ]))
            ->assertOk();

        $this->actingAs($reader)->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertSee('Old wording.')
            ->assertDontSee('Big files');

        $this->actingAs($this->editor())->postJson(route('guide.pages.publish', $page))->assertOk();

        $this->actingAs($reader)->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertSee('Click Upload file. <strong>Big files</strong> take longer.', false);
        $this->assertSame(1, $page->revisions()->count());
        $this->assertNull($page->fresh()->draft);
    }

    public function test_unknown_blocks_and_permissions_are_refused(): void
    {
        [, $page] = $this->publishedPage('Kept.');
        $editor = $this->editor();

        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), [
            'title' => 'Page', 'blocks' => [['id' => 'x1', 'type' => 'script', 'data' => []]],
        ])->assertStatus(422);

        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), [
            'title' => 'Page', 'blocks' => [['id' => 'x1', 'type' => 'divider', 'visible_to' => ['no_such_permission'], 'data' => []]],
        ])->assertStatus(422)->assertJsonValidationErrors('blocks');

        $this->assertNull($page->fresh()->draft);
    }

    public function test_hiding_a_page_and_restoring_an_older_version(): void
    {
        [$chapter, $page] = $this->publishedPage('Starting text.');
        $editor = $this->editor();

        foreach (['First version.', 'Second version.'] as $text) {
            $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), $this->draft('Page', [['type' => 'text', 'text' => $text]]))->assertOk();
            $this->postJson(route('guide.pages.publish', $page))->assertOk();
        }
        $first = $page->revisions()->reorder('id')->firstOrFail();

        $this->postJson(route('guide.pages.restore', [$page, $first]))->assertOk();
        $this->assertSame('First version.', data_get($page->fresh()->draft, 'blocks.0.data.doc.content.0.content.0.text'));

        $this->postJson(route('guide.pages.unpublish', $page))->assertOk();
        $this->actingAs($this->userWithPermissions(['view_guide']))
            ->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertNotFound();
    }

    public function test_a_page_can_be_moved_to_another_chapter(): void
    {
        $first = GuideChapter::create(['title' => 'One', 'slug' => 'one']);
        $second = GuideChapter::create(['title' => 'Two', 'slug' => 'two']);
        $moved = GuidePage::create(['guide_chapter_id' => $first->id, 'title' => 'Sign in', 'slug' => 'sign-in']);
        GuidePage::create(['guide_chapter_id' => $second->id, 'title' => 'Sign in', 'slug' => 'sign-in']);

        $this->actingAs($this->editor())->postJson(route('guide.order'), ['chapters' => [
            ['id' => $second->id, 'pages' => [$moved->id]],
            ['id' => $first->id, 'pages' => []],
        ]])->assertOk();

        $moved->refresh();
        $this->assertSame($second->id, $moved->guide_chapter_id);
        $this->assertSame('sign-in-2', $moved->slug);
        $this->assertSame(1, $second->fresh()->sort_order);
    }

    public function test_pictures_must_be_real_images_and_only_readers_can_open_them(): void
    {
        Storage::fake();
        $editor = $this->editor();

        $this->actingAs($editor)->postJson(route('guide.media.store'), [
            'file' => UploadedFile::fake()->createWithContent('photo.png', '<?php echo "not a picture";'),
        ])->assertStatus(422);

        // PHP's own upload limit counts when it is below the setting, and is named
        config(['guide.media.max_kb' => 10_000_000]);
        $this->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->create('huge.png', GuideMediaService::maxKb() + 1, 'image/png')])
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'The picture is too big. Use one under '.GuideMediaRequest::size(GuideMediaService::maxKb()).'.');
        $this->assertLessThanOrEqual(intdiv(UploadedFile::getMaxFilesize(), 1024), GuideMediaService::maxKb());

        $key = $this->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('screen.png', 40, 30)])
            ->assertCreated()
            ->assertJsonPath('width', 40)
            ->json('key');

        $this->actingAs($this->userWithPermissions(['view_guide']))->get(route('guide.media', $key))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->plainUser())->get(route('guide.media', $key))->assertForbidden();
        $this->assertSame(1, GuideMedia::count());
    }

    public function test_picture_points_stay_on_the_picture_and_are_limited(): void
    {
        Storage::fake();
        [, $page] = $this->publishedPage('Intro.');
        $key = $this->actingAs($this->editor())->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('screen.png', 40, 30)])->json('key');

        $this->putJson(route('guide.pages.draft', $page), $this->pictureDraft($key, [
            ['id' => 'm1', 'x' => 150, 'y' => -5, 'title' => '  Files  ', 'text' => "Opens\n your files.", 'extra' => 'dropped'],
            ['id' => 'm2', 'x' => 80, 'y' => 90, 'w' => 50, 'h' => 30, 'title' => 'Area'],
            ['id' => 'm3', 'x' => 10, 'y' => 10, 'w' => 0.5, 'h' => 20, 'title' => 'Too thin for a box'],
        ]))->assertOk();

        $markers = $page->fresh()->draft['blocks'][0]['data']['markers'];
        $this->assertEquals(['id' => 'm1', 'x' => 100, 'y' => 0, 'w' => 0, 'h' => 0, 'title' => 'Files', 'text' => 'Opens your files.', 'visible_to' => null], $markers[0]);
        $this->assertEquals([80, 90, 20, 10], [$markers[1]['x'], $markers[1]['y'], $markers[1]['w'], $markers[1]['h']]);
        $this->assertEquals([0, 0], [$markers[2]['w'], $markers[2]['h']]);

        $this->putJson(route('guide.pages.draft', $page), $this->pictureDraft($key, array_fill(0, 21, ['x' => 1, 'y' => 1])))->assertStatus(422);
        $this->putJson(route('guide.pages.draft', $page), $this->pictureDraft($key, [['x' => 1, 'y' => 1, 'visible_to' => ['no_such_permission']]]))->assertStatus(422);
        $this->putJson(route('guide.pages.draft', $page), $this->pictureDraft(null, [['x' => 1, 'y' => 1]]))->assertOk();
        $this->assertSame([], $page->fresh()->draft['blocks'][0]['data']['markers']);
    }

    public function test_readers_only_see_the_picture_points_meant_for_them(): void
    {
        Storage::fake();
        [$chapter, $page] = $this->publishedPage('Intro.');
        $editor = $this->editor();
        $key = $this->actingAs($editor)->postJson(route('guide.media.store'), ['file' => UploadedFile::fake()->image('screen.png', 40, 30)])->json('key');

        $draft = $this->pictureDraft($key, [
            ['x' => 10, 'y' => 10, 'title' => 'Files count', 'text' => 'How many files <b>you</b> can open.'],
            ['x' => 50, 'y' => 50, 'w' => 20, 'h' => 10, 'title' => 'Staff list', 'text' => 'Shortcuts to the user lists.', 'visible_to' => ['view_user']],
        ]);
        $draft['blocks'][] = ['id' => 's1', 'type' => 'steps', 'data' => ['items' => [[
            'id' => 'i1', 'title' => 'Open the folder', 'media' => $key,
            'markers' => [['x' => 5, 'y' => 5, 'title' => 'Role editor only', 'visible_to' => ['view_user']]],
        ]]]];
        $this->putJson(route('guide.pages.draft', $page), $draft)->assertOk();
        $this->postJson(route('guide.pages.publish', $page))->assertOk();

        $reader = $this->userWithPermissions(['view_guide']);
        $this->actingAs($reader)->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertOk()
            ->assertSee('1 of 1: Files count', false)
            ->assertSee('How many files &lt;b&gt;you&lt;/b&gt; can open.', false)
            ->assertDontSee('<b>you</b>', false)
            ->assertDontSee('Staff list')
            ->assertDontSee('Shortcuts to the user lists')
            ->assertDontSee('Role editor only');
        $this->get(route('guide.search', ['q' => 'user lists']))->assertOk()->assertDontSee('Shortcuts to the user lists');

        $this->actingAs($this->userWithPermissions(['view_guide', 'view_user']))->get(route('guide.show', [$chapter->slug, $page->slug]))
            ->assertOk()
            ->assertSee('2 of 2: Staff list', false)
            ->assertSee('Shortcuts to the user lists.')
            ->assertSee('1 of 1: Role editor only', false);
    }

    public function test_preview_shows_the_draft_as_the_chosen_role_sees_it(): void
    {
        [, $page] = $this->publishedPage('Published text.');
        $editor = $this->editor();
        $this->actingAs($editor)->putJson(route('guide.pages.draft', $page), [
            'title' => 'Page',
            'blocks' => [
                $this->textBlock('Draft for everyone.'),
                $this->textBlock('Draft for quota managers.') + ['visible_to' => ['manage_folder_quota']],
            ],
        ])->assertOk();

        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web'])->givePermissionTo('view_guide');
        $managers = Role::create(['name' => 'Quota managers', 'guard_name' => 'web'])->givePermissionTo(['view_guide', 'manage_folder_quota']);

        $this->get(route('guide.pages.preview', [$page, 'role' => $staff->id]))
            ->assertOk()
            ->assertSee('Preview as Staff')
            ->assertSee('Draft for everyone.')
            ->assertDontSee('Draft for quota managers.');
        $this->get(route('guide.pages.preview', [$page, 'role' => $managers->id]))->assertSee('Draft for quota managers.');
    }

    public function test_a_chapter_with_pages_is_not_deleted_and_reserved_addresses_are_avoided(): void
    {
        [$chapter] = $this->publishedPage('Text.');
        $editor = $this->editor();

        $this->actingAs($editor)->delete(route('guide.chapters.destroy', $chapter))->assertSessionHas('guide_error');
        $this->assertNotSoftDeleted($chapter);

        $this->post(route('guide.chapters.store'), ['title' => 'Search']);
        $this->assertSame('search-2', GuideChapter::where('title', 'Search')->value('slug'));
    }

    private function editor(): User
    {
        return $this->userWithPermissions(['view_guide', 'create_guide', 'update_guide', 'delete_guide', 'change_guide_status']);
    }

    /**
     * @return array{0:GuideChapter,1:GuidePage}
     */
    private function publishedPage(string $text): array
    {
        $chapter = GuideChapter::create(['title' => 'Files', 'slug' => 'files']);
        $page = GuidePage::create([
            'guide_chapter_id' => $chapter->id,
            'title' => 'Page',
            'slug' => 'page',
            'blocks' => [$this->textBlock($text)],
            'search_text' => $text,
            'status' => GuidePage::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        return [$chapter, $page];
    }

    private function draft(string $title, array $textNodes): array
    {
        return ['title' => $title, 'summary' => null, 'visible_to' => null, 'blocks' => [[
            'id' => 'b1',
            'type' => 'text',
            'data' => ['doc' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $textNodes]]]],
        ]]];
    }

    private function pictureDraft(?string $media, array $markers): array
    {
        return ['title' => 'Page', 'summary' => null, 'visible_to' => null, 'blocks' => [[
            'id' => 'p1',
            'type' => 'image',
            'data' => ['media' => $media, 'alt' => 'The dashboard', 'caption' => '', 'markers' => $markers],
        ]]];
    }

    private function textBlock(string $text): array
    {
        return [
            'id' => substr(md5($text), 0, 8),
            'type' => 'text',
            'data' => ['doc' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]],
        ];
    }
}
