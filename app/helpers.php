<?php

use App\Models\Setting;

if (!function_exists('setting')) {
    /**
     * Get a setting value from the database.
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (!function_exists('kwacha')) {
    /**
     * Money as customers read it: K4,500, or K4,500.50 when there are ngwee (one format everywhere).
     */
    function kwacha(float|int|string|null $amount): string
    {
        $value = (float) str_replace(',', '', (string) ($amount ?? 0));

        return 'K' . number_format($value, fmod($value, 1) ? 2 : 0);
    }
}
