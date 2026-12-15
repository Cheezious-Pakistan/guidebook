<?php

namespace Cheezious\Guide\Support;

use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Install\MenuItem;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Services\GuideReader;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Throwable;

/**
 * Is the guide set up right? Each check says what it found in plain words
 * and, when something is wrong, how to fix it. Used by guide:doctor (and the
 * settings screen).
 */
class Health
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const INFO = 'info';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly Access $access,
        private readonly ActivityLog $activityLog,
        private readonly GuideMediaService $media,
        private readonly AppScan $scan,
    ) {}

    /**
     * @return array<int,array{key:string,status:string,title:string,detail:string,fix:?string}>
     */
    public function checks(bool $probeStorage = true): array
    {
        $checks = [];

        foreach ([
            'tables' => fn () => $this->tables(),
            'permissions' => fn () => $this->permissionsCheck(),
            'readers' => fn () => $this->readers(),
            'admins' => fn () => $this->admins(),
            'layout' => fn () => $this->layout(),
            'assets' => fn () => $this->assets(),
            'storage' => fn () => $this->storage($probeStorage),
            'menu' => fn () => $this->menu(),
            'public' => fn () => $this->publicPages(),
            'screens' => fn () => $this->screens(),
            'seeders' => fn () => $this->seeders(),
            'activity' => fn () => [self::INFO, 'Activity log', ucfirst($this->activityLog->describe()).'.', null],
            'cleanup' => fn () => $this->cleanup(),
        ] as $key => $check) {
            try {
                [$status, $title, $detail, $fix] = $check();
            } catch (Throwable $e) {
                [$status, $title, $detail, $fix] = [self::FAIL, Str::headline($key), 'The check stopped: '.$e->getMessage(), null];
            }

            $checks[] = compact('key', 'status', 'title', 'detail', 'fix');
        }

        return $checks;
    }

    private function tables(): array
    {
        $missing = array_values(array_filter(['guide_chapters', 'guide_pages', 'guide_page_revisions', 'guide_media'], fn ($t) => ! Schema::hasTable($t)));

        return $missing
            ? [self::FAIL, 'Tables', 'Missing: '.implode(', ', $missing).'.', 'php artisan migrate']
            : [self::OK, 'Tables', 'All 4 guide tables are there.', null];
    }

    private function permissionsCheck(): array
    {
        if (! $this->permissions->available()) {
            return [self::FAIL, 'Permissions', 'The permission tables (spatie/laravel-permission) are missing.', 'php artisan migrate'];
        }

        if (! $this->permissions->present()) {
            return [self::FAIL, 'Permissions', 'Some guide permissions are missing.', 'php artisan guide:install'];
        }

        $where = $this->permissions->hasModules() ? ' in the module "'.config('guide.access.module.name', 'Guide Management').'"' : '';

        return [self::OK, 'Permissions', 'All '.count(Permissions::ALL)." guide permissions are there{$where}.", null];
    }

    private function readers(): array
    {
        $roles = $this->permissions->readerRoles();

        return $roles
            ? [self::OK, 'Who can read', count($roles).' '.Str::plural('role', count($roles)).' can read the guide: '.Str::limit(implode(', ', $roles), 160).'.', null]
            : [self::WARN, 'Who can read', 'No role can read the guide yet, so only admins see it.', 'Give roles the "view guide" permission on the Roles screen, or run php artisan guide:install'];
    }

    private function admins(): array
    {
        $describe = $this->access->describe();
        $role = config('permission.models.role');
        $names = (array) config('guide.access.admin_roles', ['Super Admin']);

        if (str_starts_with($describe, 'roles named') && is_string($role) && class_exists($role) && ! $role::query()->whereIn('name', $names)->exists()) {
            return [self::WARN, 'Admins', "Admins are {$describe}, but no role has that name.", "Set access.admin_roles in config/guide.php to the app's admin role"];
        }

        return [self::OK, 'Admins', "Admins (who can do everything) are found by {$describe}.", null];
    }

    private function layout(): array
    {
        $views = array_unique(array_merge(
            [(string) config('guide.layout.view', 'layouts.admin')],
            array_filter(array_column((array) config('guide.layout.rules', []), 'view')),
        ));
        $section = (string) config('guide.layout.section', 'content');

        foreach ($views as $view) {
            if (! View::exists($view)) {
                return [self::FAIL, 'Layout', "The layout {$view} does not exist.", 'Set layout.view in config/guide.php (or run php artisan guide:install)'];
            }

            if (! preg_match('/@yield\(\s*[\'"]'.preg_quote($section, '/').'[\'"]/', (string) file_get_contents(View::getFinder()->find($view)))) {
                return [self::FAIL, 'Layout', "{$view} has no @yield('{$section}'), so guide pages would be empty.", 'Set layout.section in config/guide.php'];
            }
        }

        return [self::OK, 'Layout', 'Guide pages are shown inside '.implode(', ', $views)." (section {$section}).", null];
    }

    private function assets(): array
    {
        $missing = array_filter(Assets::files(), fn ($file) => ! is_readable((string) Assets::path($file)));

        return Assets::files() && ! $missing
            ? [self::OK, 'Styles and scripts', count(Assets::files()).' files ready, served from /'.trim((string) config('guide.path', 'guide'), '/').'/assets.', null]
            : [self::FAIL, 'Styles and scripts', 'The built files are missing from the package.', 'composer reinstall cheezious/laravel-guide'];
    }

    private function storage(bool $probe): array
    {
        $disk = $this->media->diskName();

        if (config("filesystems.disks.{$disk}") === null) {
            return [self::FAIL, 'Picture storage', "The disk \"{$disk}\" is not in config/filesystems.php.", 'Set GUIDE_DISK to one of the disks in config/filesystems.php, or choose storage on the Settings screen'];
        }

        $detail = 'Pictures go to '.$this->describeDisk($disk).', under '.trim((string) config('guide.storage.path', 'guide'), '/').'/.';

        if (! $probe) {
            return [self::INFO, 'Picture storage', $detail, null];
        }

        $problem = $this->probe($this->media->disk());

        return $problem === null
            ? [self::OK, 'Picture storage', $detail.' A test file was saved, read and deleted.', null]
            : [self::FAIL, 'Picture storage', $detail.' '.$problem, 'Check the storage settings named above'];
    }

    /** A disk in plain words: where it keeps files and which env variables set it. Never shows secrets. */
    public function describeDisk(string $disk): string
    {
        $settings = (array) config("filesystems.disks.{$disk}", []);
        $env = $disk === Settings::CUSTOM_DISK ? [] : $this->scan->storageEnv($disk)['disk'];
        $from = fn (string $key) => isset($env[$key]) ? " ({$env[$key]})" : '';
        $name = $disk === Settings::CUSTOM_DISK ? 'the separate bucket set on the Settings screen' : "disk \"{$disk}\"";

        return $name.match ($settings['driver'] ?? null) {
            's3' => ': bucket '.($settings['bucket'] ?? 'not set').$from('bucket')
                .(! empty($settings['endpoint']) ? ' at '.$settings['endpoint'].$from('endpoint') : ' on AWS')
                .', access key '.(empty($settings['key']) ? 'missing' : 'set').$from('key'),
            'local' => ': the folder '.($settings['root'] ?? 'not set'),
            null => ', which is not set up',
            default => ' ('.$settings['driver'].')',
        };
    }

    /** Saves, reads and deletes a small test file. Null when that works, otherwise what went wrong. */
    public function probe(Filesystem $disk): ?string
    {
        $file = trim((string) config('guide.storage.path', 'guide'), '/').'/.health-'.Str::random(12).'.txt';

        try {
            $written = $disk->put($file, 'guide health check');
            $read = $written && $disk->get($file) === 'guide health check';
            $disk->delete($file);
        } catch (Throwable $e) {
            return 'Saving a test file failed: '.Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 200);
        }

        return $read ? null : 'A test file could not be saved and read back.';
    }

    private function menu(): array
    {
        $found = (new MenuItem($this->scan))->present();

        return $found
            ? [self::OK, 'Menu', "The menu links to the guide ({$found}).", null]
            : [self::WARN, 'Menu', 'No view links to the guide, so people can only reach it by its address.', 'php artisan guide:install (it offers a menu item that looks like the others)'];
    }

    private function publicPages(): array
    {
        if (! GuideReader::publicPagesOn()) {
            return [self::INFO, 'Public pages', 'Turned off: every page needs a log in.', null];
        }

        $titles = GuidePage::published()->where('is_public', true)->whereHas('chapter', fn ($q) => $q->active())->orderBy('title')->pluck('title');

        if ($titles->isEmpty()) {
            return [self::INFO, 'Public pages', 'No page is public, so the log in screen shows no guide link.', null];
        }

        $login = Route::has((string) config('guide.login_link.route', 'login'));

        return [
            $login || ! config('guide.login_link.enabled', true) ? self::INFO : self::WARN,
            'Public pages',
            $titles->count().' '.Str::plural('page', $titles->count()).' can be read without logging in: '.Str::limit($titles->implode(', '), 160).'.'
                .($login ? (config('guide.login_link.enabled', true) ? ' The log in screen links to the guide.' : '') : ' There is no "'.config('guide.login_link.route', 'login').'" route for the log in link.'),
            $login ? null : 'Set login_link.route in config/guide.php',
        ];
    }

    private function screens(): array
    {
        $screens = (array) config('guide.screens', []);
        $broken = array_keys(array_filter($screens, function ($label, $name) {
            $route = Route::getRoutes()->getByName($name);

            return ! $route || ! in_array('GET', $route->methods(), true) || preg_match('/\{[^}?]+\}/', $route->uri());
        }, ARRAY_FILTER_USE_BOTH));

        return match (true) {
            $screens === [] => [self::WARN, '"Go to" screens', 'None set, so writers cannot add "Go to" buttons.', 'php artisan guide:install (it lists the screens in the menu)'],
            $broken !== [] => [self::WARN, '"Go to" screens', 'These are not screens that open without details: '.implode(', ', $broken).'.', 'Remove them from screens in config/guide.php'],
            default => [self::OK, '"Go to" screens', count($screens).' screens writers can link to.', null],
        };
    }

    private function seeders(): array
    {
        $risks = $this->scan->seederRisks();

        if ($risks === []) {
            return [self::OK, 'Permission seeders', 'No seeder deletes permissions it does not list.', null];
        }

        return config('guide.access.self_heal', true)
            ? [self::INFO, 'Permission seeders', 'A seeder deletes modules or permissions it does not list ('.implode(', ', $risks).'). The guide puts its permissions, and who holds them, back after migrate and db:seed.', null]
            : [self::WARN, 'Permission seeders', 'A seeder deletes modules or permissions it does not list ('.implode(', ', $risks).'), so the guide permissions disappear on every seed.', 'Turn access.self_heal back on in config/guide.php'];
    }

    private function cleanup(): array
    {
        return config('guide.prune_media', true)
            ? [self::INFO, 'Picture cleanup', 'Pictures no page uses are deleted daily, when the app runs its scheduler (schedule:work or schedule:run). '.(int) config('guide.revisions_kept', 20).' published versions are kept per page.', null]
            : [self::INFO, 'Picture cleanup', 'Turned off: unused pictures stay. '.(int) config('guide.revisions_kept', 20).' published versions are kept per page.', null];
    }
}
