<?php

namespace App\Support;

/**
 * Redacts PII and secret-adjacent values before they hit the log stream.
 * Applied by TraceIdMiddleware to per-request log context and reusable from
 * application code that wants to log structured data safely.
 */
class LogSanitizer
{
    private const SENSITIVE_KEYS = [
        'password','password_confirmation','token','api_token','authorization',
        'otp','totp','totp_secret','secret','recovery_codes','remember_token',
        'ssn','credit_card','cvv','cookie','set-cookie','x-api-key',
    ];

    public static function scrub(array $context): array
    {
        return self::walk($context);
    }

    public static function maskEmail(?string $email): ?string
    {
        if (!$email || !str_contains($email, '@')) return $email;
        [$local, $domain] = explode('@', $email, 2);
        if (strlen($local) <= 1) return '*@' . $domain;
        return $local[0] . str_repeat('*', min(6, max(1, strlen($local) - 1))) . '@' . $domain;
    }

    private static function walk(array $in): array
    {
        $out = [];
        foreach ($in as $k => $v) {
            $keyLower = strtolower((string) $k);
            if (in_array($keyLower, self::SENSITIVE_KEYS, true)) {
                $out[$k] = '[REDACTED]';
                continue;
            }
            if (is_array($v)) {
                $out[$k] = self::walk($v);
                continue;
            }
            if (is_string($v)) {
                $out[$k] = self::truncate($v);
                continue;
            }
            $out[$k] = $v;
        }
        return $out;
    }

    private static function truncate(string $v, int $max = 500): string
    {
        if (strlen($v) > $max) return substr($v, 0, $max) . '…';
        return $v;
    }
}
