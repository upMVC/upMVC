<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Common\Helpers\RateLimiter;
use App\Etc\Application;
use App\Etc\Cache\FileCache;
use App\Etc\Config\ConfigManager;
use App\Etc\Config\Environment;
use App\Etc\Middleware\LoggingMiddleware;
use App\Etc\Security;
use PHPUnit\Framework\TestCase;

final class KernelHygieneTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'upmvc_hygiene_' . uniqid() . DIRECTORY_SEPARATOR;
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);

        $this->removeDir($this->tmpDir);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    public function testLoggingMiddlewareUsesTrustedProxyClientIp(): void
    {
        putenv('TRUSTED_PROXIES=127.0.0.1');
        $_ENV['TRUSTED_PROXIES'] = '127.0.0.1';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.42';

        $logFile = $this->tmpDir . 'requests.log';
        $mw = new LoggingMiddleware($logFile, true);
        $result = $mw->handle(['route' => '/health', 'method' => 'GET'], static fn() => 'ok');

        $this->assertSame('ok', $result);
        $this->assertFileExists($logFile);
        $content = (string) file_get_contents($logFile);
        $this->assertStringContainsString('"ip":"198.51.100.42"', $content);
    }

    public function testFileCacheHasTreatsStoredNullAsPresent(): void
    {
        $cache = new FileCache($this->tmpDir . 'cache');

        $this->assertFalse($cache->has('missing_key'));

        $cache->put('nullable_key', null, 60);
        $this->assertTrue($cache->has('nullable_key'));
        $this->assertNull($cache->get('nullable_key', 'fallback'));
    }

    public function testConfigManagerHygieneDefaults(): void
    {
        $envVarsRef = new \ReflectionProperty(Environment::class, 'vars');
        $envVarsRef->setAccessible(true);
        $envLoadedRef = new \ReflectionProperty(Environment::class, 'loaded');
        $envLoadedRef->setAccessible(true);
        $cfgLoadedRef = new \ReflectionProperty(ConfigManager::class, 'loaded');
        $cfgLoadedRef->setAccessible(true);

        $origVars = $envVarsRef->getValue();
        $origLoaded = $envLoadedRef->getValue();

        try {
            $envLoadedRef->setValue(null, true);
            $vars = is_array($origVars) ? $origVars : [];
            unset($vars['CORS_ALLOWED_HEADERS'], $vars['SESSION_LIFETIME'], $vars['REQUEST_LOGGING']);
            $envVarsRef->setValue(null, $vars);

            putenv('CORS_ALLOWED_HEADERS');
            putenv('SESSION_LIFETIME');
            putenv('REQUEST_LOGGING');
            unset($_ENV['CORS_ALLOWED_HEADERS'], $_ENV['SESSION_LIFETIME'], $_ENV['REQUEST_LOGGING']);

            $cfgLoadedRef->setValue(null, false);

            $headers = ConfigManager::get('app.cors.allowed_headers', []);
            $this->assertIsArray($headers);
            $this->assertContains('X-CSRF-Token', $headers);
            $this->assertSame(3600, ConfigManager::get('session.lifetime'));
            $this->assertTrue(ConfigManager::get('logging.requests_enabled'));

            $vars['REQUEST_LOGGING'] = 'false';
            $envVarsRef->setValue(null, $vars);
            $cfgLoadedRef->setValue(null, false);
            $this->assertFalse(ConfigManager::get('logging.requests_enabled'));
        } finally {
            $envVarsRef->setValue(null, $origVars);
            $envLoadedRef->setValue(null, $origLoaded);
            $cfgLoadedRef->setValue(null, false);
        }
    }

    public function testRateLimiterConsumeFailsClosedWhenFileCannotBeOpened(): void
    {
        $rlDir = $this->tmpDir . 'rl' . DIRECTORY_SEPARATOR;
        mkdir($rlDir, 0755, true);

        $ref = new \ReflectionProperty(RateLimiter::class, 'storageDir');
        $ref->setAccessible(true);
        $orig = $ref->getValue();

        try {
            $ref->setValue(null, $rlDir);
            $id = 'failclosed_' . uniqid();
            // Create a directory at the exact target file path so fopen('c+b') fails deterministically
            mkdir($rlDir . 'login_' . md5($id) . '.json', 0755, true);

            $res = RateLimiter::consume($id, 'login', 5, 60);
            $this->assertFalse($res['allowed']);
            $this->assertSame(0, $res['remaining']);
        } finally {
            $ref->setValue(null, $orig);
        }
    }

    public function testSecurityRateLimitFailsClosedWhenFileCannotBeOpened(): void
    {
        $id = 'sec_failclosed_' . uniqid();
        $rlDir = Application::getInstance()->path('storage/rate-limits') . DIRECTORY_SEPARATOR;
        if (!is_dir($rlDir)) {
            mkdir($rlDir, 0755, true);
        }
        $blocker = $rlDir . md5($id) . '.json';
        mkdir($blocker, 0755, true);

        try {
            $this->assertFalse(Security::rateLimit($id, 10, 60));
        } finally {
            @rmdir($blocker);
        }
    }

    public function testScopedGcDoesNotCrossDeleteRateLimitFiles(): void
    {
        $gcDir = $this->tmpDir . 'gc' . DIRECTORY_SEPARATOR;
        mkdir($gcDir, 0755, true);

        $kernelFile = $gcDir . md5('198.51.100.1') . '.json';
        $actionFile = $gcDir . 'login_' . md5('198.51.100.1') . '.json';
        file_put_contents($kernelFile, '{"attempts":[]}');
        file_put_contents($actionFile, '{"attempts":[]}');
        $old = time() - 7200;
        touch($kernelFile, $old);
        touch($actionFile, $old);

        // 1. Kernel GC deletes only {md5}.json and preserves login_{md5}.json
        $deletedKernel = Security::cleanupRateLimitFiles($gcDir, 3600);
        $this->assertSame(1, $deletedKernel);
        $this->assertFileDoesNotExist($kernelFile);
        $this->assertFileExists($actionFile);

        // 2. RateLimiter GC deletes only {action}_{md5}.json and preserves {md5}.json
        file_put_contents($kernelFile, '{"attempts":[]}');
        touch($kernelFile, $old);

        $ref = new \ReflectionProperty(RateLimiter::class, 'storageDir');
        $ref->setAccessible(true);
        $orig = $ref->getValue();
        try {
            $ref->setValue(null, $gcDir);
            $deletedAction = RateLimiter::cleanup(3600);
            $this->assertSame(1, $deletedAction);
            $this->assertFileDoesNotExist($actionFile);
            $this->assertFileExists($kernelFile);
        } finally {
            $ref->setValue(null, $orig);
        }
    }

    public function testRateLimitersFailClosedOnCorruptJsonBucket(): void
    {
        $rlDir = $this->tmpDir . 'corrupt' . DIRECTORY_SEPARATOR;
        mkdir($rlDir, 0755, true);

        $ref = new \ReflectionProperty(RateLimiter::class, 'storageDir');
        $ref->setAccessible(true);
        $orig = $ref->getValue();

        try {
            $ref->setValue(null, $rlDir);
            $id = 'corrupt_' . uniqid();
            file_put_contents($rlDir . 'login_' . md5($id) . '.json', '{truncated-json');

            $res = RateLimiter::consume($id, 'login', 10, 60);
            $this->assertFalse($res['allowed']);
            $this->assertSame(0, $res['remaining']);
        } finally {
            $ref->setValue(null, $orig);
        }

        $secId = 'sec_corrupt_' . uniqid();
        $secDir = Application::getInstance()->path('storage/rate-limits') . DIRECTORY_SEPARATOR;
        if (!is_dir($secDir)) {
            mkdir($secDir, 0755, true);
        }
        $secFile = $secDir . md5($secId) . '.json';
        file_put_contents($secFile, '{truncated-json');

        try {
            $this->assertFalse(Security::rateLimit($secId, 10, 60));
        } finally {
            @unlink($secFile);
        }
    }
}
