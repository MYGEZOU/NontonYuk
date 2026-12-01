<?php

namespace App\Libraries;

/**
 * Holds the user authenticated by ApiAuthFilter for the current request.
 */
class Auth
{
    private static ?array $user = null;

    public static function set(array $user): void
    {
        self::$user = $user;
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::$user === null ? null : (int) self::$user['user_id'];
    }

    public static function isAdmin(): bool
    {
        return self::$user !== null && self::$user['role'] === 'admin';
    }
}
