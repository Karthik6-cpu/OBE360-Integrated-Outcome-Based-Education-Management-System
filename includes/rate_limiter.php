<?php
declare(strict_types=1);

/**
 * OBE360 — Proxy-Aware Login Rate Limiter
 * Sliding-window rate limiting (5 failed attempts per 15 minutes per IP + identifier).
 */

function get_client_ip(): string
{
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim((string) $_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }
    return '0.0.0.0';
}

function rate_limit_store_path(string $key): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'obe360_ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
}

/**
 * @return array{allowed: bool, remaining: int, retry_after: int}
 */
function login_rate_limit_check(string $identifier, int $maxAttempts = 5, int $windowSeconds = 900): array
{
    $ip  = get_client_ip();
    $key = $ip . '|' . strtolower(trim($identifier));
    $path = rate_limit_store_path($key);
    $now = time();

    if (!is_file($path)) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $raw = @file_get_contents($path);
    $timestamps = json_decode($raw ?: '[]', true);
    if (!is_array($timestamps)) {
        $timestamps = [];
    }

    $cutoff = $now - $windowSeconds;
    $recent = array_values(array_filter($timestamps, static fn($ts): bool => is_int($ts) && $ts > $cutoff));

    if (count($recent) >= $maxAttempts) {
        $oldest = (int) min($recent);
        $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
        return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retryAfter];
    }

    return ['allowed' => true, 'remaining' => $maxAttempts - count($recent), 'retry_after' => 0];
}

function login_rate_limit_record_failure(string $identifier, int $windowSeconds = 900): void
{
    $ip  = get_client_ip();
    $key = $ip . '|' . strtolower(trim($identifier));
    $path = rate_limit_store_path($key);
    $now = time();
    $cutoff = $now - $windowSeconds;

    $timestamps = [];
    if (is_file($path)) {
        $decoded = json_decode((string) @file_get_contents($path), true);
        if (is_array($decoded)) {
            $timestamps = array_values(array_filter($decoded, static fn($ts): bool => is_int($ts) && $ts > $cutoff));
        }
    }
    $timestamps[] = $now;
    @file_put_contents($path, json_encode($timestamps), LOCK_EX);
}

function login_rate_limit_clear(string $identifier): void
{
    $ip  = get_client_ip();
    $key = $ip . '|' . strtolower(trim($identifier));
    $path = rate_limit_store_path($key);
    if (is_file($path)) {
        @unlink($path);
    }
}
