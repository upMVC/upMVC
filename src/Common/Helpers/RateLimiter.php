<?php

namespace App\Common\Helpers;

/**
 * RateLimiter — Action-based, file-persisted rate limiting.
 *
 * Complements Security::rateLimit() (simple boolean) with a richer API:
 * per-action defaults, remaining count, retry-after, and security logging.
 *
 * Storage: storage/rate-limits/   (blocked from direct HTTP access)
 * Logs:    storage/logs/
 *
 * Usage:
 *   $ip    = RateLimiter::getClientIp();
 *   $check = RateLimiter::checkAction($ip, 'login');
 *   if (!$check['allowed']) {
 *       http_response_code(429);
 *       die(json_encode(['error' => $check['message']]));
 *   }
 *   // …on failure:
 *   RateLimiter::recordFailure($ip, 'login');
 *   // …on success:
 *   RateLimiter::clearAttempts($ip, 'login');
 *
 * @package upMVC\Common\Helpers
 */
class RateLimiter
{
    /**
     * Default per-action limits.
     * Override individual values via environment variables:
     *   RATE_LIMIT_LOGIN_MAX, RATE_LIMIT_LOGIN_WINDOW, etc.
     */
    private static array $defaults = [
        'login'    => ['max' => 5,   'window' => 900],    // 5 / 15 min
        'signup'   => ['max' => 3,   'window' => 3600],   // 3 / 1 h
        'register' => ['max' => 3,   'window' => 3600],
        'api'      => ['max' => 100, 'window' => 3600],   // generic API
    ];

    private static string $storageDir = '';
    private static string $logDir     = '';

    // =========================================================================
    // Public API
    // =========================================================================

    /**
     * Check if an action is allowed for the given identifier.
     *
     * Note: This is a read-only peek. For atomic check-and-record under concurrent
     * bursts (preventing TOCTOU races), prefer {@see self::consume()}.
     *
     * @param string $identifier  IP address or email
     * @param string $action      e.g. 'login'
     * @param int    $maxAttempts
     * @param int    $windowSeconds
     * @return array{allowed: bool, remaining: int, retry_after: int, message?: string}
     */
    public static function check(
        string $identifier,
        string $action,
        int    $maxAttempts   = 5,
        int    $windowSeconds = 900
    ): array {
        self::ensureStorageDir();

        $file = self::filePath($identifier, $action);
        $data = self::loadData($file);
        $now  = time();

        $data['attempts'] = array_values(array_filter(
            $data['attempts'] ?? [],
            static fn(int $ts) => ($now - $ts) < $windowSeconds
        ));

        $count = count($data['attempts']);

        if ($count >= $maxAttempts) {
            $retryAfter = $windowSeconds - ($now - min($data['attempts']));
            return [
                'allowed'     => false,
                'remaining'   => 0,
                'retry_after' => max(1, $retryAfter),
                'message'     => 'Too many attempts. Try again in ' . ceil($retryAfter / 60) . ' minutes.',
            ];
        }

        return [
            'allowed'     => true,
            'remaining'   => $maxAttempts - $count,
            'retry_after' => 0,
        ];
    }

    /**
     * Check using built-in defaults (env-overridable).
     *
     * @param string $ip
     * @param string $action  Key must exist in self::$defaults or env vars
     * @return array{allowed: bool, remaining: int, retry_after: int, message?: string}
     */
    public static function checkAction(string $ip, string $action): array
    {
        $uc     = strtoupper($action);
        $max    = (int) (getenv("RATE_LIMIT_{$uc}_MAX")    ?: (self::$defaults[$action]['max']    ?? 5));
        $window = (int) (getenv("RATE_LIMIT_{$uc}_WINDOW") ?: (self::$defaults[$action]['window'] ?? 900));
        return self::check($ip, $action, $max, $window);
    }

    /**
     * Check and consume one hit in a single call (for general API action buckets).
     *
     * @param string $identifier    IP address or composite key (e.g. IP|tenant)
     * @param string $action        Bucket name
     * @param int    $maxAttempts
     * @param int    $windowSeconds
     * @return array{allowed: bool, remaining: int, retry_after: int, message?: string}
     */
    public static function consume(
        string $identifier,
        string $action,
        int    $maxAttempts   = 60,
        int    $windowSeconds = 60
    ): array {
        self::ensureStorageDir();
        $file = self::filePath($identifier, $action);

        $locked = self::withFileLock($file, static function (array $data) use ($maxAttempts, $windowSeconds): array {
            $now = time();
            $attempts = array_values(array_filter(
                $data['attempts'] ?? [],
                static fn(int $ts) => ($now - $ts) < $windowSeconds
            ));

            $count = count($attempts);
            if ($count >= $maxAttempts) {
                $retryAfter = $windowSeconds - ($now - min($attempts));
                return [
                    'data'   => ['attempts' => $attempts],
                    'write'  => false,
                    'result' => [
                        'allowed'     => false,
                        'remaining'   => 0,
                        'retry_after' => max(1, $retryAfter),
                        'message'     => 'Too many attempts. Try again in ' . ceil($retryAfter / 60) . ' minutes.',
                    ],
                ];
            }

            $attempts[] = $now;
            return [
                'data'   => ['attempts' => $attempts],
                'write'  => true,
                'result' => [
                    'allowed'     => true,
                    'remaining'   => max(0, $maxAttempts - count($attempts)),
                    'retry_after' => 0,
                ],
            ];
        });

        if (!$locked['ok']) {
            // Fail-closed: storage/lock failure must not silently bypass rate limiting.
            return [
                'allowed'     => false,
                'remaining'   => 0,
                'retry_after' => max(1, $windowSeconds),
                'message'     => 'Rate limiter unavailable. Please try again later.',
            ];
        }

        self::maybeCleanup(self::maxConfiguredWindow($windowSeconds));
        return $locked['result'];
    }

    /**
     * Record a failed attempt under an exclusive file lock.
     * Logs an error if the bucket file cannot be locked or persisted.
     */
    public static function recordFailure(string $identifier, string $action): void
    {
        self::ensureStorageDir();
        $file = self::filePath($identifier, $action);

        $locked = self::withFileLock($file, static function (array $data): array {
            $attempts   = is_array($data['attempts'] ?? null) ? $data['attempts'] : [];
            $attempts[] = time();
            return [
                'data'   => ['attempts' => $attempts],
                'write'  => true,
                'result' => null,
            ];
        });

        if (!$locked['ok']) {
            error_log('RateLimiter::recordFailure failed to persist bucket for action ' . $action);
            return;
        }

        self::maybeCleanup(self::maxConfiguredWindow(3600));
    }

    /**
     * Clear all recorded attempts (call on successful action).
     */
    public static function clearAttempts(string $identifier, string $action): void
    {
        $file = self::filePath($identifier, $action);
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * Client IP for rate limiting.
     *
     * Default: only $_SERVER['REMOTE_ADDR'].
     * When REMOTE_ADDR ∈ TRUSTED_PROXIES (exact or CIDR): honour right-most untrusted X-Forwarded-For hop.
     * X-Real-IP only when TRUST_X_REAL_IP=true and X-Forwarded-For is absent.
     * CF-Connecting-IP only when TRUST_CF_HEADER=true (never implicit on Nginx/ALB).
     */
    public static function getClientIp(): string
    {
        return \App\Etc\TrustedProxies::clientIp();
    }

    /**
     * Delete stale RateLimiter action files ({action}_{32-hex-md5}.json) older than $maxAgeSeconds.
     * Never touches kernel Security::rateLimit() files ({32-hex-md5}.json).
     */
    public static function cleanup(int $maxAgeSeconds = 3600): int
    {
        self::ensureStorageDir();
        $deleted = 0;
        $now     = time();
        foreach (glob(self::$storageDir . '*.json') ?: [] as $f) {
            if (!preg_match('/^[a-zA-Z0-9_-]+_[a-f0-9]{32}\.json$/', basename($f))) {
                continue;
            }
            $mtime = @filemtime($f);
            if ($mtime !== false && ($now - $mtime) > $maxAgeSeconds && @unlink($f)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    // =========================================================================
    // Security Logging
    // =========================================================================

    /**
     * Append a failed-login line to storage/logs/failed-logins.log.
     */
    public static function logFailedLogin(string $email, string $status = 'FAILED', ?int $attemptNumber = null): void
    {
        self::ensureLogDir();
        $email = self::sanitizeLogField($email);
        $status = self::sanitizeLogField($status);
        $info = $attemptNumber ? " ({$attemptNumber} attempt(s))" : '';
        $line = sprintf("[%s] IP: %s | Email: %s | %s%s\n",
            date('Y-m-d H:i:s'), self::getClientIp(), $email, $status, $info);
        @file_put_contents(self::$logDir . 'failed-logins.log', $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Append a successful-login line to storage/logs/logins.log.
     */
    public static function logSuccessfulLogin(string $email): void
    {
        self::ensureLogDir();
        $email = self::sanitizeLogField($email);
        $line = sprintf("[%s] IP: %s | Email: %s | SUCCESS\n",
            date('Y-m-d H:i:s'), self::getClientIp(), $email);
        @file_put_contents(self::$logDir . 'logins.log', $line, FILE_APPEND | LOCK_EX);
    }

    private static function sanitizeLogField(string $value): string
    {
        return str_replace(["\r", "\n"], '', $value);
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    private static function ensureStorageDir(): void
    {
        if (self::$storageDir === '') {
            self::$storageDir = self::storageRoot()
                . DIRECTORY_SEPARATOR . 'rate-limits'
                . DIRECTORY_SEPARATOR;
        }
        if (!is_dir(self::$storageDir)) {
            mkdir(self::$storageDir, 0755, true);
            file_put_contents(self::$storageDir . '.htaccess', "Require all denied\n");
        }
    }

    private static function ensureLogDir(): void
    {
        if (self::$logDir === '') {
            self::$logDir = self::storageRoot()
                . DIRECTORY_SEPARATOR . 'logs'
                . DIRECTORY_SEPARATOR;
        }
        if (!is_dir(self::$logDir)) {
            mkdir(self::$logDir, 0755, true);
            file_put_contents(self::$logDir . '.htaccess', "Require all denied\n");
        }
    }

    private static function storageRoot(): string
    {
        if (class_exists(\App\Etc\Application::class)) {
            try {
                return rtrim(\App\Etc\Application::getInstance()->path('storage'), '\\/');
            } catch (\Throwable) {
                // Fall through when Application is not bootstrapped (unit tests)
            }
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage';
    }

    private static function filePath(string $identifier, string $action): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $action)) {
            throw new \InvalidArgumentException('Invalid rate-limit action name');
        }
        return self::$storageDir . $action . '_' . md5($identifier) . '.json';
    }

    private static function loadData(string $file): array
    {
        if (!file_exists($file)) {
            return ['attempts' => []];
        }

        $fp = @fopen($file, 'rb');
        if ($fp === false) {
            return ['attempts' => []];
        }

        try {
            if (flock($fp, LOCK_SH)) {
                $content = stream_get_contents($fp);
                flock($fp, LOCK_UN);
                $decoded = json_decode((string) $content, true);
                return is_array($decoded) ? $decoded : ['attempts' => []];
            }
        } finally {
            fclose($fp);
        }

        return ['attempts' => []];
    }

    /**
     * Execute a read-modify-write cycle under an exclusive file lock (prevents TOCTOU races).
     * Returns ['ok' => false, 'result' => null] if opening, locking, or writing fails so callers can fail closed.
     *
     * @template T
     * @param callable(array<string, mixed>): array{data: array<string, mixed>, write: bool, result: T} $callback
     * @return array{ok: true, result: T}|array{ok: false, result: null}
     */
    private static function withFileLock(string $file, callable $callback): array
    {
        $fp = @fopen($file, 'c+b');
        if ($fp === false) {
            return ['ok' => false, 'result' => null];
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return ['ok' => false, 'result' => null];
            }

            rewind($fp);
            $raw = stream_get_contents($fp);
            if ($raw === false) {
                flock($fp, LOCK_UN);
                return ['ok' => false, 'result' => null];
            }

            if ($raw === '') {
                $data = ['attempts' => []];
            } else {
                $decoded = json_decode($raw, true);
                if (!is_array($decoded) || !is_array($decoded['attempts'] ?? null)) {
                    // Fail-closed on corrupt/truncated bucket state instead of resetting to empty
                    flock($fp, LOCK_UN);
                    return ['ok' => false, 'result' => null];
                }
                $data = $decoded;
            }

            $outcome = $callback($data);

            if ($outcome['write']) {
                $payload = json_encode($outcome['data']);
                if ($payload === false || !rewind($fp)) {
                    flock($fp, LOCK_UN);
                    return ['ok' => false, 'result' => null];
                }
                // Write before truncating so a failed write does not wipe the existing bucket.
                $written = fwrite($fp, $payload);
                if ($written === false || $written !== strlen($payload)) {
                    flock($fp, LOCK_UN);
                    return ['ok' => false, 'result' => null];
                }
                $truncated = ftruncate($fp, $written);
                $flushed   = fflush($fp);
                if (!$truncated || !$flushed) {
                    flock($fp, LOCK_UN);
                    return ['ok' => false, 'result' => null];
                }
            }

            flock($fp, LOCK_UN);
            return ['ok' => true, 'result' => $outcome['result']];
        } finally {
            fclose($fp);
        }
    }

    private static function maxConfiguredWindow(int $currentWindow): int
    {
        $max = max(3600, $currentWindow);
        foreach (array_keys(self::$defaults) as $action) {
            $envVal = (int) (getenv('RATE_LIMIT_' . strtoupper($action) . '_WINDOW') ?: 0);
            if ($envVal > $max) {
                $max = $envVal;
            }
        }
        return $max;
    }

    private static function maybeCleanup(int $maxAgeSeconds): void
    {
        try {
            if (random_int(1, 100) === 1) {
                self::cleanup($maxAgeSeconds);
            }
        } catch (\Throwable) {
            // Non-fatal
        }
    }
}
