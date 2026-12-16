<?php

namespace Cheezious\Guide\Console;

use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Install\MenuItem;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Support\Installed;
use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\NullOutput;
use Throwable;

/**
 * Takes the guide out of the app again, before `composer remove`: its pictures,
 * its tables, the permissions and modules it added (not the app's own), the menu
 * item guide:install added and config/guide.php. Only the guide's own migrations
 * are rolled back, whatever batch they ran in.
 */
class UninstallCommand extends Command
{
    protected $signature = 'guide:uninstall
        {--force : Do not ask first}
        {--keep-pictures : Leave the picture files on their disk}
        {--keep-config : Leave config/guide.php}';

    protected $description = 'Remove the guide from this app: its pages, pictures, tables, permissions, menu item and config';

    public function handle(Migrator $migrator, AppScan $scan, GuideMediaService $media): int
    {
        $path = realpath(__DIR__.'/../../database/migrations');
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $ours = array_values(array_intersect($ran, array_keys($migrator->getMigrationFiles([$path]))));
        $menu = new MenuItem($scan);
        $items = $menu->removals();
        $config = $scan->base.'/config/guide.php';
        $pictures = Installed::has('guide_media') && ! $this->option('keep-pictures') ? GuideMedia::query()->count() : 0;
        $pages = Installed::has('guide_pages') ? DB::table('guide_pages')->count() : 0;

        $this->components->warn('This removes the guide from the app:');
        $this->components->bulletList(array_filter([
            "{$pages} ".str('page')->plural($pages).', with their history and settings ('.count($ours).' guide migrations rolled back)',
            $pictures ? "{$pictures} picture ".str('file')->plural($pictures).' on their disk' : null,
            'The guide permissions and modules it added; the app\'s own are kept',
            ...array_map(fn ($item) => $item['manual']
                ? "A link to the guide in {$item['file']} near line {$item['line']}: it does not look like the item guide:install adds, so remove it by hand"
                : "The Guide menu item in {$item['file']}", $items),
            is_file($config) && ! $this->option('keep-config') ? 'config/guide.php' : null,
        ]));

        if (! $this->option('force') && ! $this->confirm('Remove all of it?', false)) {
            $this->components->info('Nothing was changed.');

            return self::FAILURE;
        }

        if ($pictures) {
            $this->deletePictures($media);
        }

        if ($ours !== []) {
            // reset() with the package's path rolls back only migrations found there
            $migrator->setOutput(new NullOutput);
            $rolledBack = $migrator->usingConnection(null, fn () => $migrator->reset([$path]));
            $this->components->info(count($rolledBack).' guide '.str('migration')->plural(count($rolledBack)).' rolled back.');
        }

        foreach ($items as $item) {
            if (! $item['manual']) {
                $menu->remove($item);
                $this->components->info("Removed the Guide menu item from {$item['file']}.");
            }
        }

        if (is_file($config) && ! $this->option('keep-config')) {
            unlink($config);
            $this->components->info('Deleted config/guide.php.');

            if ($this->laravel instanceof CachesConfiguration && $this->laravel->configurationIsCached()) {
                $this->call('config:clear');
            }
        }

        $this->newLine();
        $this->components->info('Done. Now run: composer remove cheezious/guidebook');

        return self::SUCCESS;
    }

    private function deletePictures(GuideMediaService $media): void
    {
        $left = 0;

        GuideMedia::query()->each(function (GuideMedia $picture) use ($media, &$left) {
            try {
                $disk = $media->diskFor($picture);
                $disk->delete($picture->path);
                $left += $disk->exists($picture->path) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
                $left++;
            }
        });

        $left === 0
            ? $this->components->info('Deleted the picture files.')
            : $this->components->warn("{$left} picture ".str('file')->plural($left).' could not be deleted; they stay under '.trim((string) config('guide.storage.path', 'guide'), '/').'/ on their disk.');
    }
}
