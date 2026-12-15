<?php

namespace Cheezious\Guide\Support;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Throwable;

/**
 * Keeps the guide's permissions after migrate and db:seed.
 *
 * Some apps' permission seeders delete every module or permission they do not
 * list. Before those commands run this notes who holds each guide permission;
 * afterwards it creates any missing guide permission and gives them back. A
 * first install lets every role read, as the migration does.
 */
final class PermissionGuard
{
    private const COMMANDS = ['migrate', 'migrate:fresh', 'migrate:refresh', 'db:seed'];

    private ?array $snapshot = null;

    public function __construct(private readonly Permissions $permissions) {}

    public function starting(CommandStarting $event): void
    {
        $this->snapshot = null;

        if (! $this->watches($event->command, $event->input->hasParameterOption('--pretend'))) {
            return;
        }

        try {
            $this->snapshot = $this->permissions->snapshot();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function finished(CommandFinished $event): void
    {
        if ($this->snapshot === null || $event->exitCode !== 0 || ! $this->watches($event->command, false)) {
            return;
        }

        try {
            $this->permissions->restore($this->snapshot);
        } catch (Throwable $e) {
            report($e);
        } finally {
            $this->snapshot = null;
        }
    }

    private function watches(?string $command, bool $pretend): bool
    {
        return in_array($command, self::COMMANDS, true) && ! $pretend && config('guide.access.self_heal', true);
    }
}
