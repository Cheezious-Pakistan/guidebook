<?php

namespace Cheezious\Guide\Console;

use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Support\Installed;
use Cheezious\Guide\Support\Settings;
use Illuminate\Console\Command;

class PruneGuideMedia extends Command
{
    protected $signature = 'guide:prune-media
        {--dry-run : Only count what would be deleted}
        {--scheduled : Run by the scheduler: skipped when cleanup is turned off}';

    protected $description = 'Delete guide pictures that no page, draft or kept version uses any more';

    public function handle(GuideMediaService $media, Settings $settings): int
    {
        $settings->apply();

        if (! Installed::guide()) {
            $this->components->warn('The guide tables are not there yet. Run php artisan migrate.');

            return self::SUCCESS;
        }

        if ($this->option('scheduled') && ! config('guide.prune_media', true)) {
            return self::SUCCESS;
        }

        $count = $media->prune(now()->subDays(max(1, (int) config('guide.prune_after_days', 1))), (bool) $this->option('dry-run'));

        $this->info($this->option('dry-run')
            ? "{$count} unused guide picture(s) would be deleted."
            : "{$count} unused guide picture(s) deleted.");

        return self::SUCCESS;
    }
}
