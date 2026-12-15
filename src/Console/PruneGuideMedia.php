<?php

namespace Cheezious\Guide\Console;

use Cheezious\Guide\Services\GuideMediaService;
use Illuminate\Console\Command;

class PruneGuideMedia extends Command
{
    protected $signature = 'guide:prune-media {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete guide pictures that no page, draft or kept version uses any more';

    public function handle(GuideMediaService $media): int
    {
        $count = $media->prune(now()->subDay(), (bool) $this->option('dry-run'));

        $this->info($this->option('dry-run')
            ? "{$count} unused guide picture(s) would be deleted."
            : "{$count} unused guide picture(s) deleted.");

        return self::SUCCESS;
    }
}
