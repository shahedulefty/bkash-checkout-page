<?php

declare(strict_types=1);

final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        start_secure_session();
        if (empty($_SESSION[self::KEY]) || !is_string($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . esc(self::token()) . '">';
    }

    public static function verify(?string $token): bool
    {
        start_secure_session();
        $expected = $_SESSION[self::KEY] ?? null;
        if (!is_string($expected) || !is_string($token) || $expected === '' || $token === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }
}
