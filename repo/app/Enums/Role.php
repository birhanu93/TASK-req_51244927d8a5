<?php

namespace App\Enums;

final class Role
{
    public const ADMIN = 'admin';
    public const EDITOR = 'editor';
    public const AUTHOR = 'author';
    public const USER = 'user';

    public const ALL = [self::ADMIN, self::EDITOR, self::AUTHOR, self::USER];

    public static function rank(string $role): int
    {
        return match ($role) {
            self::ADMIN => 4,
            self::EDITOR => 3,
            self::AUTHOR => 2,
            self::USER => 1,
            default => 0,
        };
    }
}
