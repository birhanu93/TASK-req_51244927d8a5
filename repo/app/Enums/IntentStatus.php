<?php

namespace App\Enums;

final class IntentStatus
{
    public const SUBMITTED = 'submitted';
    public const IN_REVIEW = 'in_review';
    public const ACCEPTED = 'accepted';
    public const WAITLISTED = 'waitlisted';
    public const CLOSED = 'closed';
    public const WITHDRAWN = 'withdrawn';

    public const ALL = [
        self::SUBMITTED, self::IN_REVIEW, self::ACCEPTED,
        self::WAITLISTED, self::CLOSED, self::WITHDRAWN,
    ];

    public const ACTIVE = [self::SUBMITTED, self::IN_REVIEW, self::ACCEPTED, self::WAITLISTED];
    public const TERMINAL = [self::CLOSED, self::WITHDRAWN];

    public static function label(string $status): string
    {
        return match ($status) {
            self::SUBMITTED => 'Submitted',
            self::IN_REVIEW => 'In Review',
            self::ACCEPTED => 'Accepted',
            self::WAITLISTED => 'Waitlisted',
            self::CLOSED => 'Closed',
            self::WITHDRAWN => 'Withdrawn',
            default => ucfirst($status),
        };
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::SUBMITTED => 'bg-sky-100 text-sky-800',
            self::IN_REVIEW => 'bg-amber-100 text-amber-800',
            self::ACCEPTED => 'bg-emerald-100 text-emerald-800',
            self::WAITLISTED => 'bg-indigo-100 text-indigo-800',
            self::CLOSED => 'bg-slate-200 text-slate-700',
            self::WITHDRAWN => 'bg-rose-100 text-rose-800',
            default => 'bg-slate-100 text-slate-700',
        };
    }
}
