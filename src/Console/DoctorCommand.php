<?php

namespace Cheezious\Guide\Console;

use Cheezious\Guide\Support\Health;
use Cheezious\Guide\Support\Settings;
use Illuminate\Console\Command;

class DoctorCommand extends Command
{
    protected $signature = 'guide:doctor
        {--no-storage-test : Do not save a test file to the picture storage}
        {--json : Print the checks as JSON}';

    protected $description = 'Check that the guide is set up right, with a fix for anything that is not';

    public function handle(Health $health, Settings $settings): int
    {
        $settings->apply();

        $checks = $health->checks(! $this->option('no-storage-test'));
        $failed = count(array_filter($checks, fn ($c) => $c['status'] === Health::FAIL));

        if ($this->option('json')) {
            $this->line((string) json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $labels = [Health::OK => '<fg=green>OK</>', Health::INFO => '<fg=blue>Info</>', Health::WARN => '<fg=yellow>Check</>', Health::FAIL => '<fg=red>Problem</>'];

        $this->newLine();

        foreach ($checks as $check) {
            $this->components->twoColumnDetail("<options=bold>{$check['title']}</>", $labels[$check['status']]);
            $this->line('  '.$check['detail']);

            if ($check['fix']) {
                $this->line("  <fg=yellow>Fix:</> {$check['fix']}");
            }

            $this->newLine();
        }

        $warnings = count(array_filter($checks, fn ($c) => $c['status'] === Health::WARN));

        match (true) {
            $failed > 0 => $this->components->error("{$failed} ".str('problem')->plural($failed).' to fix before the guide works.'),
            $warnings > 0 => $this->components->warn("The guide works; {$warnings} ".str('thing')->plural($warnings).' to check.'),
            default => $this->components->info('The guide is set up right.'),
        };

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
