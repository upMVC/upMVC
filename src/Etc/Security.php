<?php
/**
 * Security.php - Security Utilities and Protection
 * 
 * This class provides security features for upMVC:
 * - CSRF token generation and validation
 * - Rate limiting by identifier (IP, user, etc.)
 * - Input sanitization (XSS protection)
 * - Input validation with rules
 * 
 * Features:
 * - Timing-safe CSRF validation using hash_equals()
 * - In-memory rate limiting (suitable for single-server setups)
 * - Recursive array sanitization
 * - Rule-based validation (email, URL, int, length constraints)
 * 
 * Usage:
 * - CSRF: Security::csrfToken() in forms, Security::validateCsrf() on submit
 * - Rate Limit: Security::rateLimit($ip, 100, 3600) // 100 requests per hour
 * - Sanitize: $clean = Security::sanitizeInput($_POST)
 * - Validate: $errors = Security::validateInput($data, $rules)
 * 
 * @package upMVC
 * @author BitsHost
 * @copyright 2023 BitsHost
 * @license MIT License
 * @link https://bitshost.biz/
 */

namespace App\Etc;

class Security
{
    // ========================================
    // Properties
    // ========================================
    
    // ========================================
    // CSRF Protection
    // ========================================
    
    /**
     * Generate or retrieve CSRF token
     * 
     * Creates a cryptographically secure CSRF token and stores it in session.
     * Returns existing token if already generated in current session.
     * 
     * @return string 64-character hexadecimal CSRF token
     * 
     * @example
     * // In form template
     * <input type="hidden" name="csrf_token" value="<?php echo Security::csrfToken(); ?>">
     */
    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Validate CSRF token using timing-safe comparison
     * 
     * Validates submitted token against session token using hash_equals()
     * to prevent timing attacks.
     * 
     * @param string $token CSRF token from form submission
     * @return bool True if token is valid, false otherwise
     * 
     * @example
     * // In controller
     * if (!Security::validateCsrf($_POST['csrf_token'])) {
     *     die('CSRF validation failed');
     * }
     */
    public static function validateCsrf(string $token): bool
    {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    // ========================================
    // Rate Limiting
    // ========================================
    
    /**
     * Check rate limit for identifier (atomic, fail-closed, file-persisted under storage/rate-limits/).
     *
     * Tracks requests per identifier (IP address, user ID, etc.) within
     * a time window using an exclusive file lock. Fails closed (returns false)
     * if the bucket file cannot be opened, locked, parsed, or persisted.
     *
     * @param string $identifier Unique key — typically TrustedProxies::clientIp() or "user_<id>"
     * @param int    $maxRequests Maximum allowed attempts in the window (default: 100)
     * @param int    $timeWindow  Window size in seconds (default: 3600 = 1 hour)
     * @return bool  TRUE if under limit and the request is allowed; FALSE if blocked or on I/O failure
     */
    public static function rateLimit(string $identifier, int $maxRequests = 100, int $timeWindow = 3600): bool
    {
        $storageDir = self::rateLimitDir();
        $file       = $storageDir . md5($identifier) . '.json';
        $now        = time();

        $fp = @fopen($file, 'c+b');
        if ($fp === false) {
            // Fail-closed: if rate-limit state cannot be opened, do not silently bypass the limit.
            return false;
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return false;
            }

            rewind($fp);
            $raw = stream_get_contents($fp);
            if ($raw === false) {
                flock($fp, LOCK_UN);
                return false;
            }

            if ($raw === '') {
                $data = ['attempts' => []];
            } else {
                $decoded = json_decode($raw, true);
                if (!is_array($decoded) || !is_array($decoded['attempts'] ?? null)) {
                    // Fail-closed on corrupt/truncated bucket state instead of resetting to empty
                    flock($fp, LOCK_UN);
                    return false;
                }
                $data = $decoded;
            }

            // Drop attempts outside the current window
            $attempts = array_values(array_filter(
                $data['attempts'],
                static fn(int $ts) => ($now - $ts) < $timeWindow
            ));

            if (count($attempts) >= $maxRequests) {
                flock($fp, LOCK_UN);
                return false;
            }

            // Record this attempt atomically under the same exclusive lock.
            // Write before truncating so a failed write does not wipe the existing bucket.
            $attempts[] = $now;
            $payload    = json_encode(['attempts' => $attempts]);
            if ($payload === false || !rewind($fp)) {
                flock($fp, LOCK_UN);
                return false;
            }

            $written = fwrite($fp, $payload);
            if ($written === false || $written !== strlen($payload)) {
                flock($fp, LOCK_UN);
                return false;
            }

            $truncated = ftruncate($fp, $written);
            $flushed   = fflush($fp);
            flock($fp, LOCK_UN);

            if (!$truncated || !$flushed) {
                return false;
            }
        } finally {
            fclose($fp);
        }

        // Probabilistic GC (1%) scoped strictly to Security::rateLimit() files ({md5}.json)
        try {
            if (random_int(1, 100) === 1) {
                self::cleanupRateLimitFiles($storageDir, self::maxConfiguredRateLimitWindow($timeWindow), $now);
            }
        } catch (\Throwable) {
            // Non-fatal
        }

        return true;
    }

    private static function maxConfiguredRateLimitWindow(int $currentWindow): int
    {
        $max = max(3600, $currentWindow);
        foreach (['RATE_LIMIT_WINDOW', 'RATE_LIMIT_LOGIN_WINDOW', 'RATE_LIMIT_SIGNUP_WINDOW', 'RATE_LIMIT_REGISTER_WINDOW', 'RATE_LIMIT_API_WINDOW'] as $key) {
            $envVal = (int) (getenv($key) ?: 0);
            if ($envVal > $max) {
                $max = $envVal;
            }
        }
        return $max;
    }

    /**
     * Delete stale Security::rateLimit() files ({32-hex-md5}.json) older than $maxAgeSeconds.
     * Never touches RateLimiter action buckets ({action}_{md5}.json).
     */
    public static function cleanupRateLimitFiles(?string $storageDir = null, int $maxAgeSeconds = 3600, ?int $now = null): int
    {
        $dir    = $storageDir ?? self::rateLimitDir();
        $now    = $now ?? time();
        $cutoff = $now - $maxAgeSeconds;
        $deleted = 0;

        foreach (glob(rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . '*.json') ?: [] as $stale) {
            if (!preg_match('/^[a-f0-9]{32}\.json$/', basename($stale))) {
                continue;
            }
            $mtime = @filemtime($stale);
            if ($mtime !== false && $mtime < $cutoff && @unlink($stale)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Resolve (and create if needed) the rate-limit storage directory.
     */
    private static function rateLimitDir(): string
    {
        $dir = Application::getInstance()->path('storage/rate-limits') . DIRECTORY_SEPARATOR;

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
            file_put_contents($dir . '.htaccess', "Require all denied\n");
        }

        return $dir;
    }
    
    // ========================================
    // Input Sanitization
    // ========================================
    
    /**
     * Sanitize input to prevent XSS attacks
     * 
     * Recursively sanitizes strings and arrays using htmlspecialchars().
     * Trims whitespace and converts special characters to HTML entities.
     * 
     * Safe for displaying user input in HTML context.
     * 
     * @param mixed $input Input to sanitize (string, array, or other)
     * @return mixed Sanitized input (same type as input)
     * 
     * @example
     * // Sanitize POST data
     * $clean = Security::sanitizeInput($_POST);
     * 
     * @example
     * // Sanitize single string
     * $cleanName = Security::sanitizeInput($_POST['name']);
     * 
     * @example
     * // Sanitize nested array
     * $cleanData = Security::sanitizeInput([
     *     'user' => ['name' => '<script>alert(1)</script>']
     * ]);
     * // Result: ['user' => ['name' => '&lt;script&gt;alert(1)&lt;/script&gt;']]
     */
    public static function sanitizeInput($input): mixed
    {
        // Recursively sanitize arrays
        if (is_array($input)) {
            return array_map([self::class, 'sanitizeInput'], $input);
        }
        
        // Sanitize strings
        if (is_string($input)) {
            return htmlspecialchars(trim($input), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        
        // Return other types unchanged
        return $input;
    }
    
    // ========================================
    // Input Validation
    // ========================================
    
    /**
     * Validate input data against rules
     * 
     * Validates data array against validation rules and returns array of errors.
     * Returns empty array if all validations pass.
     * 
     * Supported rule types:
     * - required: Field must not be empty
     * - type: 'email', 'url', 'int'
     * - min_length: Minimum string length
     * - max_length: Maximum string length
     * 
     * @param array $data Data to validate (e.g., $_POST)
     * @param array $rules Validation rules per field
     * @return array Associative array of errors ['field' => 'error message']
     * 
     * @example
     * // Basic validation
     * $rules = [
     *     'email' => ['required' => true, 'type' => 'email'],
     *     'name' => ['required' => true, 'min_length' => 3, 'max_length' => 50],
     *     'age' => ['type' => 'int']
     * ];
     * 
     * $errors = Security::validateInput($_POST, $rules);
     * if (!empty($errors)) {
     *     // Handle validation errors
     *     foreach ($errors as $field => $error) {
     *         echo "$field: $error<br>";
     *     }
     * }
     * 
     * @example
     * // With custom error handling
     * $errors = Security::validateInput($data, [
     *     'username' => ['required' => true, 'min_length' => 5],
     *     'website' => ['type' => 'url']
     * ]);
     */
    public static function validateInput(array $data, array $rules): array
    {
        $errors = [];
        
        foreach ($rules as $field => $rule) {
            $value = $data[$field] ?? null;
            
            // Check required fields
            if (isset($rule['required']) && $rule['required'] && empty($value)) {
                $errors[$field] = "Field {$field} is required";
                continue;
            }
            
            // Validate non-empty values
            if (!empty($value)) {
                // Type validation
                if (isset($rule['type'])) {
                    switch ($rule['type']) {
                        case 'email':
                            if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                                $errors[$field] = "Invalid email format";
                            }
                            break;
                        case 'url':
                            if (!filter_var($value, FILTER_VALIDATE_URL)) {
                                $errors[$field] = "Invalid URL format";
                            }
                            break;
                        case 'int':
                            if (!filter_var($value, FILTER_VALIDATE_INT)) {
                                $errors[$field] = "Must be an integer";
                            }
                            break;
                    }
                }
                
                // Length validation
                if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
                    $errors[$field] = "Minimum length is {$rule['min_length']}";
                }
                
                if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
                    $errors[$field] = "Maximum length is {$rule['max_length']}";
                }
            }
        }
        
        return $errors;
    }
}





