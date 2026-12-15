<?php

namespace App\Support;

/**
 * Phone numbers are typed every way: 0977 123 456, +260977123456, 260-977-123456, 977123456.
 * The key is what they share, so "0977..." and "+260977..." find the same person.
 */
class Phone
{
    /** Zambian numbers become their 9 national digits (977123456); other numbers keep all their digits. */
    public static function key(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) === 12 && str_starts_with($digits, '260')) {
            $digits = substr($digits, 3);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? $digits : null;
    }

    /** Looks like a phone number rather than an email or a username. */
    public static function looksLikePhone(string $value): bool
    {
        return !str_contains($value, '@') && preg_match('/^[\d\s+\-()]{9,20}$/', trim($value)) === 1;
    }

    /** 0977 123 456 for a Zambian key, otherwise the digits as they are. */
    public static function display(?string $key): string
    {
        if ($key !== null && strlen($key) === 9) {
            return '0'.substr($key, 0, 2).' '.substr($key, 2, 3).' '.substr($key, 5);
        }

        return (string) $key;
    }
}
