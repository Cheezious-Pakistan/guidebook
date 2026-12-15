<?php

namespace Cheezious\Guide\Support;

use Cheezious\Guide\Models\GuideSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Values changed on the Settings screen. They are laid over config/guide.php
 * when a guide screen (or the log in link, help button or a guide command)
 * runs, so everything that reads config('guide...') sees them. Values equal to
 * config/guide.php are not stored, so the config file stays the default.
 *
 * Secrets (a separate bucket's access keys) are stored encrypted with the
 * app key and never sent back to the browser.
 */
class Settings
{
    public const SECRETS = ['storage.custom.key', 'storage.custom.secret'];

    /** The disk name used for a separate S3 or MinIO bucket set on the Settings screen. */
    public const CUSTOM_DISK = 'guide_custom';

    /**
     * Per config repository: the config values saved settings replaced (key => value before),
     * so a long-running worker can put them back when a setting is reset.
     */
    private static ?\WeakMap $replaced = null;

    private ?array $values = null;

    /** The table exists (remembered once true: tables do not disappear while the app runs). */
    private static bool $table = false;

    private bool $applied = false;

    /**
     * Saved values: dotted key => value, secrets decrypted.
     *
     * @return array<string,mixed>
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $this->values = [];

        try {
            if (! self::$table && ! (self::$table = Schema::hasTable('guide_settings'))) {
                return $this->values;
            }

            foreach (GuideSetting::query()->get(['key', 'value', 'encrypted']) as $row) {
                try {
                    $this->values[$row->key] = json_decode($row->encrypted ? Crypt::decryptString($row->value) : $row->value, true);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->all()) ? $this->all()[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /** What config/guide.php (or the package) says, ignoring saved values. */
    public function default(string $key): mixed
    {
        $replaced = $this->replaced();

        return array_key_exists($key, $replaced) ? $replaced[$key] : config('guide.'.$key);
    }

    /** Lays the saved values over config/guide.php for this request. */
    public function apply(): void
    {
        if ($this->applied) {
            return;
        }

        $this->applied = true;
        $repository = app('config');

        foreach ($this->replaced() as $key => $before) {
            config(['guide.'.$key => $before]);
        }

        $values = array_filter($this->all(), fn ($key) => ! str_starts_with($key, 'storage.custom.') && $key !== 'storage.mode', ARRAY_FILTER_USE_KEY);

        // Registered whenever it is set, so pictures saved there keep showing after switching away
        config(['filesystems.disks.'.self::CUSTOM_DISK => $custom = $this->customDisk()]);
        Storage::forgetDisk(self::CUSTOM_DISK);

        if ($custom !== null && $this->get('storage.mode') === 'custom') {
            $values['storage.disk'] = self::CUSTOM_DISK;
        }

        $replaced = [];

        foreach ($values as $key => $value) {
            $replaced[$key] = config('guide.'.$key);
            config(['guide.'.$key => $value]);
        }

        self::$replaced ??= new \WeakMap;
        self::$replaced[$repository] = $replaced;
    }

    /**
     * Saves values; null, '' or the config value removes a saved value.
     *
     * @param  array<string,mixed>  $values
     * @return array<string,array{0:mixed,1:mixed}> key => [before, after] for what changed
     */
    public function put(array $values, mixed $userId = null): array
    {
        $changes = [];

        foreach ($values as $key => $value) {
            $secret = in_array($key, self::SECRETS, true);
            $before = $this->has($key) ? $this->get($key) : $this->default($key);
            $reset = $value === null || $value === '' || (! $secret && ! str_starts_with($key, 'storage.') && $value === $this->default($key));

            if ($reset) {
                GuideSetting::where('key', $key)->delete();
                $after = $this->default($key);
            } else {
                $json = (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                GuideSetting::updateOrCreate(['key' => $key], [
                    'value' => $secret ? Crypt::encryptString($json) : $json,
                    'encrypted' => $secret,
                    'updated_by' => $userId,
                ]);
                $after = $value;
            }

            if ($before !== $after) {
                $changes[$key] = [$before, $after];
            }
        }

        $this->values = null;
        $this->applied = false;
        $this->apply();

        return $changes;
    }

    /** @return array<string,mixed> */
    private function replaced(): array
    {
        $repository = app('config');

        return self::$replaced !== null && isset(self::$replaced[$repository]) ? self::$replaced[$repository] : [];
    }

    /**
     * The separate bucket set on the Settings screen, as a filesystems disk (or null).
     *
     * @param  array<string,mixed>|null  $values  values to use instead of the saved ones (to test before saving)
     * @return array<string,mixed>|null
     */
    public function customDisk(?array $values = null): ?array
    {
        $get = fn (string $key) => $values !== null ? ($values[$key] ?? null) : $this->get('storage.custom.'.$key);

        if (! $get('bucket')) {
            return null;
        }

        return array_filter([
            'driver' => 's3',
            'key' => $get('key'),
            'secret' => $get('secret'),
            'region' => $get('region') ?: 'us-east-1',
            'bucket' => $get('bucket'),
            'endpoint' => $get('endpoint') ?: null,
            'use_path_style_endpoint' => (bool) $get('path_style'),
            'throw' => true,
        ], fn ($v) => $v !== null);
    }
}
