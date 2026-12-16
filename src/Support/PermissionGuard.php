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
 * afterwards (even when the command failed half way) it creates any missing
 * guide permission and gives them back. Roles the command created can read
 * under the install policy, and a first install lets every role read, as the
 * migration does. Commands called from inside a watched one (a seeder running
 * Artisan::call) are part of it: only the outermost one is restored.
 */
final class PermissionGuard
{
    private const COMMANDS = ['migrate', 'migrate:fresh', 'migrate:refresh', 'db:seed'];

    // Rebuild the database: user ids can point at different people afterwards
    private const REBUILDS = ['migrate:fresh', 'migrate:refresh'];

    /** @var array<int,array{input: object, command: string, snapshot: ?array, roles: array<int,string>}> */
    private array $running = [];

    public function __construct(private readonly Permissions $permissions) {}

    public function starting(CommandStarting $event): void
    {
        $entry = ['input' => $event->input, 'command' => (string) $event->command, 'snapshot' => null, 'roles' => []];
        $inside = array_filter($this->running, fn (array $outer) => $outer['snapshot'] !== null) !== [];

        if (! $inside && $this->watches($event->command, $event->input->hasParameterOption('--pretend'))) {
            try {
                $entry['snapshot'] = $this->permissions->snapshot();
                $entry['roles'] = $this->permissions->roleNames();
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->running[] = $entry;
    }

    public function finished(CommandFinished $event): void
    {
        // Pop back to this command's entry (one left behind by a crash goes with it)
        do {
            $entry = array_pop($this->running);
        } while ($entry !== null && $entry['input'] !== $event->input);

        if ($entry === null || $entry['snapshot'] === null) {
            return;
        }

        $snapshot = $entry['snapshot'];

        if (in_array($entry['command'], self::REBUILDS, true)) {
            $snapshot['models'] = [];
        }

        try {
            $this->permissions->restore($snapshot);
            $this->permissions->grantReadingToRolesOtherThan($entry['roles']);
        } catch (Throwable $e) {
            // After a failed command (no database, say) the command's own error is the one to read
            if ($event->exitCode === 0) {
                report($e);
            }
        }
    }

    private function watches(?string $command, bool $pretend): bool
    {
        return in_array($command, self::COMMANDS, true) && ! $pretend && config('guide.access.self_heal', true);
    }
}
