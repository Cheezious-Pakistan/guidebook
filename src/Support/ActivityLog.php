<?php

namespace Cheezious\Guide\Support;

use Cheezious\Guide\Events\GuideActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Writes what writers do (publish, hide, delete...) to the app's activity log.
 *
 * "auto" finds an activity_logs table and fills the columns it has: the
 * model/label/message shape or the entity_type/entity_id shape. A
 * GuideActivity event is always dispatched, so apps can log it their own way.
 * Logging never stops the guide from working.
 */
class ActivityLog
{
    /** @var array<int,string>|null */
    private ?array $columns = null;

    public function record(string $action, Model $subject, string $message, array $newData = [], array $oldData = []): void
    {
        event(new GuideActivity($action, $subject, $message, $newData, $oldData));

        $table = config('guide.activity_log.table', 'activity_logs');

        if (config('guide.activity_log.driver', 'auto') !== 'auto' || ! $this->columns($table)) {
            return;
        }

        $user = auth()->user();
        $candidates = [
            'action' => $action,
            'model' => class_basename($subject),
            'model_id' => $subject->getKey(),
            // Most apps keep these in string(255) columns
            'label' => mb_substr((string) ($subject->getAttribute('title') ?? ('Guide '.str_replace('_', ' ', (string) $subject->getAttribute('key')))), 0, 255),
            'message' => mb_substr($message, 0, 255),
            'entity_type' => class_basename($subject),
            'entity_id' => $subject->getKey(),
            'old_data' => $oldData ? json_encode($oldData) : null,
            'new_data' => $newData ? json_encode($newData) : null,
            'user_id' => $user?->getAuthIdentifier(),
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $row = Columns::complete($table, array_intersect_key(array_filter($candidates, fn ($value) => $value !== null), array_flip($this->columns($table))));

        try {
            // A savepoint inside the caller's transaction: on PostgreSQL a failed insert would abort all of it
            DB::transaction(fn () => DB::table($table)->insert($row));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Where guide actions are written, in plain words. */
    public function describe(): string
    {
        $table = config('guide.activity_log.table', 'activity_logs');

        if (config('guide.activity_log.driver', 'auto') !== 'auto') {
            return 'turned off; only the GuideActivity event is sent';
        }

        $columns = $this->columns($table);

        return match (true) {
            $columns === [] => "no {$table} table with an action column; only the GuideActivity event is sent",
            in_array('model', $columns, true) => "written to {$table} (action, model, label, message)",
            in_array('entity_type', $columns, true) => "written to {$table} (action, entity type and id)",
            default => "written to {$table} (the columns it has)",
        };
    }

    /** @return array<int,string> */
    private function columns(string $table): array
    {
        return $this->columns ??= Schema::hasTable($table) && Schema::hasColumn($table, 'action')
            ? Schema::getColumnListing($table)
            : [];
    }
}
