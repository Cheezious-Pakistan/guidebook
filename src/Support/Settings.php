<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Arr;

/**
 * Values changed on the Settings screen. Until that screen exists (P3) this
 * returns the defaults, so config/guide.php is the only source.
 */
class Settings
{
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get([], $key, $default);
    }
}
