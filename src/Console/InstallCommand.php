<?php

namespace Cheezious\Guide\Console;

use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Install\ConfigWriter;
use Cheezious\Guide\Install\MenuItem;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;

class InstallCommand extends Command
{
    protected $signature = 'guide:install
        {--yes : Accept every suggestion without asking}
        {--force : Replace config/guide.php if it already exists}
        {--no-menu : Leave the menu as it is}
        {--dry-run : Only show what would change}';

    protected $description = 'Set up the guide for this app: match its look, create the tables and permissions, add it to the menu';

    private const THEME_LABELS = [
        'accent' => 'Main colour', 'ink' => 'Text', 'muted' => 'Quiet text', 'paper' => 'Page',
        'surface' => 'Cards', 'line' => 'Lines', 'mark' => 'Highlight', 'danger' => 'Danger',
        'radius' => 'Corners', 'font' => 'Font', 'font_url' => 'Web font',
    ];

    public function handle(AppScan $scan, Permissions $permissions, Access $access, ActivityLog $activityLog, GuideMediaService $media): int
    {
        $dry = (bool) $this->option('dry-run');
        $menu = new MenuItem($scan);
        [$values, $sources, $summary] = $this->findings($scan, $menu);

        $this->components->info('What I found in this app');
        $this->report($scan, $menu, $values, $sources, $access, $activityLog, $media, $permissions);

        $this->writeConfig($scan, $values, $sources, $summary, $dry);
        $this->createTables($dry);
        $this->ensurePermissions($permissions, $dry);

        if (! $this->option('no-menu')) {
            $this->addToMenu($menu, $dry);
        }

        $this->newLine();
        $this->components->info($dry
            ? 'Dry run: nothing was changed.'
            : 'Done. Open /'.trim((string) config('guide.path', 'guide'), '/').' and check the setup any time with php artisan guide:doctor.');

        return self::SUCCESS;
    }

    /** @return array{0:array<string,mixed>,1:array<string,string>,2:array<int,string>} */
    private function findings(AppScan $scan, MenuItem $menu): array
    {
        $layout = $scan->layout();
        $theme = $scan->theme();
        $offsets = $scan->offsets();
        $values = $sources = $summary = [];

        if ($layout['view'] !== null) {
            $values['layout.view'] = $layout['view'];
            $values['layout.section'] = $layout['section'];
            $sources['layout.view'] = "used by {$layout['uses']} views";
            $summary[] = "Layout: {$layout['view']} (used by {$layout['uses']} views), section \"{$layout['section']}\".";

            if ($layout['title_section'] !== null) {
                $values['layout.title_section'] = $layout['title_section'];
            }
        }

        if ($layout['others']) {
            $summary[] = 'Other layouts: '.implode(', ', array_map(fn ($v, $n) => "{$v} ({$n} views)", array_keys($layout['others']), $layout['others']))
                .'. If some readers use one of them, add a rule under layout.rules.';
        }

        foreach (['offset_top' => 'Top bar', 'gutter' => 'Content padding'] as $key => $label) {
            [$px, $source] = $offsets[$key];

            if ($px !== null) {
                $values["layout.{$key}"] = $px;
                $sources["layout.{$key}"] = (string) $source;
            }

            $summary[] = $px !== null ? "{$label}: {$px}px ({$source})." : "{$label}: not found, kept ".config("guide.layout.{$key}").'px.';
        }

        foreach ($theme['values'] as $key => $value) {
            $values["theme.{$key}"] = $value;
            $sources["theme.{$key}"] = $theme['found'][$key];
        }

        $kept = array_diff(array_keys(self::THEME_LABELS), array_keys($theme['values']));
        $summary[] = $theme['values']
            ? 'Colours and font: from the app\'s stylesheets (notes next to each value).'.($kept ? ' Kept the guide\'s own: '.implode(', ', $kept).'.' : '')
            : 'Colours and font: none found, kept the guide\'s own.';

        $screens = array_filter($menu->links(), function ($label, $name) {
            $route = Route::getRoutes()->getByName($name);

            return $route && in_array('GET', $route->methods(), true) && ! preg_match('/\{[^}?]+\}/', $route->uri());
        }, ARRAY_FILTER_USE_BOTH);

        if ($screens) {
            $values['screens'] = $screens;
            $summary[] = 'Screens for "Go to" buttons: '.count($screens).' from the menu.';
        }

        return [$values, $sources, $summary];
    }

    private function report(AppScan $scan, MenuItem $menu, array $values, array $sources, Access $access, ActivityLog $activityLog, GuideMediaService $media, Permissions $permissions): void
    {
        $layout = $scan->layout();
        $rows = [
            'Layout' => $layout['view'] ? "{$layout['view']}, section {$layout['section']}" : 'not found, keeping '.config('guide.layout.view'),
        ];

        if ($layout['others']) {
            $rows['Other layouts'] = implode(', ', array_keys($layout['others']));
        }

        foreach (['offset_top' => 'Top bar', 'gutter' => 'Content padding'] as $key => $label) {
            $rows[$label] = isset($values["layout.{$key}"]) ? $values["layout.{$key}"].'px, '.$sources["layout.{$key}"] : 'not found, keeping '.config("guide.layout.{$key}").'px';
        }

        foreach (self::THEME_LABELS as $key => $label) {
            $rows[$label] = isset($values["theme.{$key}"])
                ? Str::limit((string) $values["theme.{$key}"], 48).', '.$sources["theme.{$key}"]
                : 'not found, keeping the guide\'s own';
        }

        $disk = $media->diskName();
        $env = $scan->storageEnv($disk)['disk'];
        $settings = (array) config("filesystems.disks.{$disk}", []);
        $from = fn (string $key) => isset($env[$key]) ? " ({$env[$key]})" : '';
        $storage = match ($settings['driver'] ?? null) {
            's3' => "disk \"{$disk}\": bucket ".($settings['bucket'] ?? 'not set').$from('bucket')
                .(! empty($settings['endpoint']) ? ' at '.$settings['endpoint'].$from('endpoint') : ' on AWS')
                .', access key '.(empty($settings['key']) ? 'missing' : 'set').$from('key'),
            null => "disk \"{$disk}\" is not in config/filesystems.php",
            default => "disk \"{$disk}\" ({$settings['driver']})",
        };

        $rows += [
            'Admins' => $access->describe(),
            'Permissions' => $permissions->available()
                ? ($permissions->hasModules() ? 'in their own module, "'.config('guide.access.module.name').'"' : 'not grouped (no modules table)')
                : 'permission tables not migrated yet',
            'Activity log' => $activityLog->describe(),
            'Picture storage' => $storage,
            'Permission seeders' => ($risks = $scan->seederRisks())
                ? 'one deletes what it does not list ('.implode(', ', $risks).'); guide permissions will be put back after migrate and db:seed'
                : 'none delete what they do not list',
            'Screens' => isset($values['screens']) ? count($values['screens']).' from the menu' : 'none found',
            'Menu' => ($found = $menu->present()) ? "already links to the guide ({$found})" : (($plan = $menu->plan()) ? "a Guide item can go in {$plan['file']}" : 'not found'),
        ];

        foreach ($rows as $label => $value) {
            $this->components->twoColumnDetail($label, OutputFormatter::escape((string) $value));
        }
    }

    private function writeConfig(AppScan $scan, array $values, array $sources, array $summary, bool $dry): void
    {
        $path = $scan->base.'/config/guide.php';

        if (is_file($path) && ! $this->option('force')) {
            if ($dry || $this->option('yes') || ! $this->confirm('config/guide.php already exists. Replace it with what was found? Changes made in it will be lost.', false)) {
                $this->components->warn('config/guide.php is kept as it is'.($dry ? '.' : ' (use --force to replace it).'));

                return;
            }
        }

        if ($dry) {
            $this->components->info('Would write config/guide.php with what was found.');

            return;
        }

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, ConfigWriter::render((string) file_get_contents(__DIR__.'/../../config/guide.php'), $values, $sources, $summary));
        $this->components->info('Wrote config/guide.php with what was found.');
    }

    private function createTables(bool $dry): void
    {
        if (Schema::hasTable('guide_pages')) {
            return;
        }

        if ($dry) {
            $this->components->info('Would create the guide tables.');

            return;
        }

        if ($this->option('yes') || $this->confirm('Create the guide tables and permissions now?', true)) {
            $this->call('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations'), '--realpath' => true, '--force' => true]);
        }
    }

    private function ensurePermissions(Permissions $permissions, bool $dry): void
    {
        if (! $permissions->available()) {
            $this->components->warn('The permission tables are not there yet: run php artisan migrate, then this again.');

            return;
        }

        if ($dry) {
            return;
        }

        $permissions->sync();
        $role = config('permission.models.role');

        if ($permissions->readerRoles() === [] && is_string($role) && $role::query()->exists()
            && ($this->option('yes') || $this->confirm('No role can read the guide yet. Let every role read it?', true))) {
            $permissions->grantReadingToAllRoles();
            $this->components->info('Every role can now read the guide.');
        }
    }

    private function addToMenu(MenuItem $menu, bool $dry): void
    {
        if ($menu->present()) {
            return;
        }

        $plan = $menu->plan();

        if ($plan === null) {
            $this->components->warn("Could not find the menu. Add a link to route('guide.index') inside @guidecan('view_guide') ... @endguidecan.");

            return;
        }

        $this->newLine();
        $this->line("  A Guide item for the menu, a copy of \"{$plan['template']}\", in {$plan['file']} before line {$plan['line']}:");
        $this->newLine();

        foreach (explode("\n", $plan['snippet']) as $line) {
            $this->line('  <fg=green>+ '.OutputFormatter::escape($line).'</>');
        }

        $this->newLine();

        if ($dry) {
            return;
        }

        if ($this->option('yes') || $this->confirm('Add this item to the menu?', true)) {
            $menu->apply($plan);
            $this->components->info("Added the Guide item to {$plan['file']}.");
        }
    }
}
