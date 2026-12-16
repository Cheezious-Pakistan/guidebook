<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Install\ConfigWriter;
use Cheezious\Guide\Install\Css;
use Cheezious\Guide\Install\MenuItem;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * guide:install finds what to match in the app's own files, and guide:doctor
 * says whether the setup works. The fixture apps are shaped like the
 * Cheezious projects: a sidebar with @can items and a yellow brand, and a
 * tab-indented sub-nav whose body text is white on a dark page.
 */
class InstallTest extends TestCase
{
    use RefreshDatabase;

    private ?string $appDir = null;

    protected function tearDown(): void
    {
        if ($this->appDir !== null) {
            (new Filesystem)->deleteDirectory($this->appDir);
        }

        parent::tearDown();
    }

    public function test_the_scan_finds_the_layout_look_and_risks_of_a_sidebar_app(): void
    {
        $scan = new AppScan($this->fixture('sidebar'));
        $layout = $scan->layout();
        $theme = $scan->theme()['values'];

        $this->assertSame(['layouts.admin', 3, 'content', 'title', ['layouts.learner' => 1]], [$layout['view'], $layout['uses'], $layout['section'], $layout['title_section'], $layout['others']]);
        $this->assertSame([
            'accent' => '#FFCA08',
            'ink' => '#111111',
            'paper' => '#FAFAF7',
            'line' => '#E5E7EB',
            'muted' => '#6B7280',
            'danger' => '#DC2626',
            'radius' => 10,
            'font' => 'Figtree',
            'font_url' => 'https://fonts.googleapis.com/css2?family=Figtree:wght@400;600&display=swap',
        ], $theme);
        $this->assertSame('.btn-primary --bs-btn-bg in public/admin/css/app.css', $scan->theme()['found']['accent']);
        $this->assertSame(['offset_top' => [64, '.topbar height'], 'gutter' => [28, '.content-area padding']], $scan->offsets());
        $this->assertSame(['database/seeders/ModulesAndPermissionsSeeder.php:7', 'database/seeders/ModulesAndPermissionsSeeder.php:20'], $scan->seederRisks());
        $this->assertSame(['default' => 'FILESYSTEM_DISK', 'disk' => [
            'key' => 'AWS_ACCESS_KEY_ID', 'secret' => 'AWS_SECRET_ACCESS_KEY', 'region' => 'AWS_DEFAULT_REGION', 'bucket' => 'AWS_BUCKET', 'endpoint' => 'AWS_ENDPOINT',
        ]], $scan->storageEnv('s3'));
    }

    public function test_light_text_on_a_dark_page_is_not_taken_for_the_guides_text(): void
    {
        $scan = new AppScan($this->fixture('subnav'));
        $theme = $scan->theme()['values'];

        $this->assertSame('page', $scan->layout()['section']);
        $this->assertSame(['#10B981', '#1F2937'], [$theme['accent'], $theme['ink']]);
        $this->assertArrayNotHasKey('paper', $theme);
        $this->assertSame([64, 25], [$scan->offsets()['offset_top'][0], $scan->offsets()['gutter'][0]]);
    }

    public function test_css_reading_survives_imports_stray_braces_and_media_queries(): void
    {
        $css = new Css("@import url('https://x.test/css?family=A:wght@400;700&display=swap');\n:root{--a:var(--b, #abc);--t:rgba(0,0,0,.5)}\n.x{color:red}}\n@media print{.btn{background:#000}}\n.btn{background:var(--a) !important}");

        $this->assertSame(['#AABBCC', 'background'], $css->color('.btn', ['background']));
        $this->assertNull(Css::hex($css->resolve('var(--t)')));
        $this->assertSame([16, 0, 12], [Css::px('1rem'), Css::px('0'), Css::px('12px')]);
    }

    public function test_the_guide_item_is_a_copy_of_the_last_top_level_menu_item(): void
    {
        $menu = new MenuItem(new AppScan($base = $this->copy('sidebar')));
        $plan = $menu->plan();

        $this->assertSame(['resources/views/layouts/admin.blade.php', 40, 'Activity Logs'], [$plan['file'], $plan['line'], $plan['template']]);
        $this->assertSame(implode("\n", [
            "        @if (Route::has('guide.index'))",
            "            @guidecan('view_guide')",
            "                <a href=\"{{ route('guide.index') }}\" class=\"nav-link {{ request()->routeIs('guide.*') ? 'active' : '' }}\" title=\"Guide\" data-bs-title=\"Guide\">",
            '                    <i class="bi bi-book"></i> <span>Guide</span>',
            '                </a>',
            '            @endguidecan',
            '        @endif',
        ]), $plan['snippet']);
        $this->assertSame(['dashboard' => 'Dashboard', 'users.index' => 'Users', 'activity-logs.index' => 'Activity Logs', 'profile.edit' => 'Your profile'], $menu->links());
        $this->assertNull($menu->present());

        $menu->apply($plan);
        $lines = file($base.'/resources/views/layouts/admin.blade.php', FILE_IGNORE_NEW_LINES);

        $this->assertSame(['        @endcan', '', "        @if (Route::has('guide.index'))"], array_slice($lines, 37, 3));
        $this->assertSame(['        @endif', '', '    </div>'], array_slice($lines, 45, 3));
        $this->assertSame('resources/views/layouts/admin.blade.php', $menu->present());
    }

    public function test_an_unwrapped_tab_indented_item_gets_the_permission_check_added(): void
    {
        $plan = (new MenuItem(new AppScan($this->fixture('subnav'))))->plan();

        $this->assertSame(implode("\n", [
            "\t\t@if (Route::has('guide.index'))",
            "\t\t\t@guidecan('view_guide')",
            "\t\t\t\t<a href=\"{{ route('guide.index') }}\" class=\"subnav-link {{ request()->routeIs('guide.*') ? 'active' : '' }}\">",
            "\t\t\t\t\t<i class=\"fa-solid fa-book\"></i> {{ __('Guide') }}",
            "\t\t\t\t</a>",
            "\t\t\t@endguidecan",
            "\t\t@endif",
        ]), $plan['snippet']);
        $this->assertSame(14, $plan['line']);
    }

    public function test_the_config_keeps_the_package_comments_and_notes_where_values_came_from(): void
    {
        $text = ConfigWriter::render(
            (string) file_get_contents(__DIR__.'/../../config/guide.php'),
            ['layout.view' => 'layouts.app', 'layout.title_section' => null, 'theme.accent' => '#123456', 'screens' => ['dashboard' => 'Dashboard']],
            ['theme.accent' => '.btn-primary in app.css'],
            ['Layout: layouts.app.'],
        );
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'guide').'.php', $text);
        $config = require $file;
        unlink($file);

        $this->assertStringContainsString("'view' => env('GUIDE_LAYOUT', 'layouts.app'),", $text);
        $this->assertStringContainsString("'accent' => '#123456', // .btn-primary in app.css", $text);
        $this->assertStringContainsString("| Layout: layouts.app.\n*/\n\nreturn [", $text);
        $this->assertStringContainsString('| Colours, corners and font.', $text);
        $this->assertSame(['layouts.app', null, '#123456', ['dashboard' => 'Dashboard']], [
            $config['layout']['view'], $config['layout']['title_section'], $config['theme']['accent'], $config['screens'],
        ]);
    }

    public function test_installing_writes_the_config_adds_the_menu_item_and_lets_roles_read(): void
    {
        $this->appAt($base = $this->copy('sidebar'));
        Role::create(['name' => 'Staff', 'guard_name' => 'web']);

        $this->assertSame(0, Artisan::call('guide:install', ['--yes' => true]));
        $this->assertOutputHas(['Main colour', '#FFCA08', 'one deletes what it does not list']);

        $config = require $base.'/config/guide.php';
        $this->assertSame(['layouts.admin', 64, 28, '#FFCA08', 10], [
            $config['layout']['view'], $config['layout']['offset_top'], $config['layout']['gutter'], $config['theme']['accent'], $config['theme']['radius'],
        ]);
        $this->assertSame(['dashboard' => 'Dashboard', 'users.index' => 'Users', 'profile.edit' => 'Your profile'], $config['screens']);
        $this->assertStringContainsString("@guidecan('view_guide')", (string) file_get_contents($base.'/resources/views/layouts/admin.blade.php'));
        $this->assertTrue(Role::findByName('Staff')->hasPermissionTo('view_guide'));

        file_put_contents($base.'/config/guide.php', '<?php return [];');
        $this->assertSame(0, Artisan::call('guide:install', ['--yes' => true]));
        $this->assertOutputHas(['config/guide.php is kept as it is']);
        $this->assertSame('<?php return [];', file_get_contents($base.'/config/guide.php'));
        $this->assertSame(1, substr_count((string) file_get_contents($base.'/resources/views/layouts/admin.blade.php'), "@guidecan('view_guide')"));
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $this->appAt($base = $this->copy('sidebar'));
        $before = file_get_contents($base.'/resources/views/layouts/admin.blade.php');

        $this->assertSame(0, Artisan::call('guide:install', ['--dry-run' => true]));
        $this->assertOutputHas(['a copy of "Activity Logs", in resources/views/layouts/admin.blade.php before line 40', "@guidecan('view_guide')", 'Dry run: nothing was changed.']);

        $this->assertFileDoesNotExist($base.'/config/guide.php');
        $this->assertSame($before, file_get_contents($base.'/resources/views/layouts/admin.blade.php'));
    }

    public function test_the_doctor_tests_storage_and_checks_the_layout(): void
    {
        Storage::fake('local');
        $this->appAt($this->copy('sidebar'));
        config(['guide.screens' => ['dashboard' => 'Dashboard', 'users.show' => 'User']]);

        $this->assertSame(0, Artisan::call('guide:doctor'));
        $this->assertOutputHas(['A test file was saved, read and deleted.', 'These are not screens that open without details: users.show.', 'No view links to the guide']);
        $this->assertSame([], Storage::disk('local')->allFiles('guide'));

        config(['guide.layout.view' => 'layouts.gone']);
        $this->assertSame(0, Artisan::call('guide:doctor', ['--no-storage-test' => true]));
        $this->assertOutputHas(["The layout layouts.gone does not exist, so logged-in readers get the guide's own simple layout"]);

        config(['guide.layout.view' => 'layouts.admin', 'guide.layout.section' => 'body']);
        $this->assertSame(1, Artisan::call('guide:doctor', ['--no-storage-test' => true]));
        $this->assertOutputHas(["layouts.admin has no @yield('body')"]);
    }

    private function assertOutputHas(array $texts): void
    {
        $output = (string) preg_replace('/\s+/', ' ', Artisan::output());

        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $output);
        }
    }

    public function test_uninstalling_removes_what_the_guide_added_and_leaves_the_app(): void
    {
        Storage::fake('local');
        $this->appAt($base = $this->copy('sidebar'));
        $layout = $base.'/resources/views/layouts/admin.blade.php';
        $before = (string) file_get_contents($layout);
        $menu = new MenuItem(new AppScan($base));
        $menu->apply($menu->plan());
        file_put_contents($base.'/resources/views/users/index.blade.php', '<a href="{{ route(\'guide.index\') }}">Help</a>');
        file_put_contents($base.'/config/guide.php', '<?php return [];');
        $this->app->setBasePath($base);
        $picture = app(GuideMediaService::class)->store(UploadedFile::fake()->image('screen.png', 20, 10), $this->superAdmin());

        try {
            // Asked first, and nothing happens without a yes
            $this->assertSame(1, Artisan::call('guide:uninstall', ['--no-interaction' => true]));
            $this->assertTrue(Schema::hasTable('guide_pages'));

            $this->assertSame(0, Artisan::call('guide:uninstall', ['--force' => true]));
            $this->assertOutputHas(['3 guide migrations rolled back.', 'Removed the Guide menu item from resources/views/layouts/admin.blade.php.', 'resources/views/users/index.blade.php near line 1']);

            foreach (['guide_chapters', 'guide_pages', 'guide_page_revisions', 'guide_media', 'guide_settings', 'guide_owned'] as $table) {
                $this->assertFalse(Schema::hasTable($table), $table);
            }
            $this->assertSame(0, DB::table('permissions')->where('name', 'like', '%guide%')->count());
            $this->assertTrue(DB::table('permissions')->where('name', 'view_user')->exists(), 'the app\'s permissions stay');
            $this->assertFalse(DB::table('modules')->where('slug', 'guide_management')->exists());
            $this->assertSame($before, file_get_contents($layout), 'the layout is as it was');
            $this->assertStringContainsString("route('guide.index')", (string) file_get_contents($base.'/resources/views/users/index.blade.php'), 'a link of the app\'s own is left');
            $this->assertFileDoesNotExist($base.'/config/guide.php');
            Storage::disk('local')->assertMissing($picture->path);
        } finally {
            // Server databases cannot roll schema changes back with the test
            if (! Schema::hasTable('guide_pages')) {
                $this->artisan('migrate', ['--force' => true]);
            }
        }
    }

    public function test_the_menu_item_comes_out_as_it_went_in(): void
    {
        $base = $this->copy('subnav');
        $layout = $base.'/resources/views/layouts/admin.blade.php';
        $shapes = [
            (string) file_get_contents($layout),
            // Items apart, the last one right before the menu closes: a blank line goes in before the item
            "<nav class=\"sidebar\">\n    <a href=\"{{ route('dashboard') }}\" class=\"nav-link\">Dashboard</a>\n\n    @can('view_user')\n        <a href=\"{{ route('users.index') }}\" class=\"nav-link\">Users</a>\n    @endcan\n</nav>\n@yield('content')\n",
        ];

        foreach ($shapes as $shape) {
            file_put_contents($layout, $shape);
            $menu = new MenuItem(new AppScan($base));
            $menu->apply($menu->plan());
            $this->assertNotSame($shape, file_get_contents($layout));

            $menu->remove($menu->removals()[0]);

            $this->assertSame($shape, file_get_contents($layout));
        }
    }

    private function fixture(string $name): string
    {
        return __DIR__.'/../Fixtures/apps/'.$name;
    }

    /** A copy of a fixture app that a test may change. */
    private function copy(string $name): string
    {
        $this->appDir = sys_get_temp_dir().'/guide-app-'.uniqid();
        (new Filesystem)->copyDirectory($this->fixture($name), $this->appDir);

        return $this->appDir;
    }

    /** Runs the guide's commands against the app at $base, with the routes its menu links to. */
    private function appAt(string $base): void
    {
        $this->app->instance(AppScan::class, new AppScan($base));

        foreach (['/dashboard' => 'dashboard', '/users' => 'users.index', '/users/{user}' => 'users.show', '/logs/{day}' => 'activity-logs.index', '/profile' => 'profile.edit'] as $uri => $name) {
            Route::get($uri, fn () => 'ok')->name($name);
        }

        Route::getRoutes()->refreshNameLookups();
    }
}
