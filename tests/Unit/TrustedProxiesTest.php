<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Etc\TrustedProxies;
use PHPUnit\Framework\TestCase;

final class TrustedProxiesTest extends TestCase
{
    private const SERVER_KEYS = ['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'];

    /** @var array<string, mixed> */
    private array $serverBackup = [];

    protected function setUp(): void
    {
        foreach (self::SERVER_KEYS as $key) {
            if (array_key_exists($key, $_SERVER)) {
                $this->serverBackup[$key] = $_SERVER[$key];
            }
            unset($_SERVER[$key]);
        }
    }

    protected function tearDown(): void
    {
        putenv('TRUSTED_PROXIES');
        putenv('TRUST_CF_HEADER');
        putenv('TRUST_X_REAL_IP');
        unset($_ENV['TRUSTED_PROXIES'], $_ENV['TRUST_CF_HEADER'], $_ENV['TRUST_X_REAL_IP']);

        foreach (self::SERVER_KEYS as $key) {
            unset($_SERVER[$key]);
        }
        foreach ($this->serverBackup as $key => $value) {
            $_SERVER[$key] = $value;
        }
    }

    private function trustProxies(string $list): void
    {
        putenv('TRUSTED_PROXIES=' . $list);
        $_ENV['TRUSTED_PROXIES'] = $list;
    }

    public function testExactIpMatch(): void
    {
        $this->trustProxies('10.0.0.5');
        $this->assertTrue(TrustedProxies::contains('10.0.0.5'));
        $this->assertFalse(TrustedProxies::contains('10.0.0.6'));
    }

    public function testCidrMatch(): void
    {
        $this->trustProxies('10.0.0.0/8');
        $this->assertTrue(TrustedProxies::contains('10.1.2.3'));
        $this->assertFalse(TrustedProxies::contains('11.0.0.1'));
    }

    public function testTrustCfHeaderDefaultsFalse(): void
    {
        putenv('TRUST_CF_HEADER');
        unset($_ENV['TRUST_CF_HEADER']);
        $this->assertFalse(TrustedProxies::trustCfConnectingIp());
    }

    public function testTrustCfHeaderOptIn(): void
    {
        putenv('TRUST_CF_HEADER=true');
        $_ENV['TRUST_CF_HEADER'] = 'true';
        $this->assertTrue(TrustedProxies::trustCfConnectingIp());
    }

    public function testClientIpIgnoresForwardedHeadersWithoutTrustedProxies(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.5';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        $_SERVER['HTTP_X_REAL_IP'] = '5.6.7.8';

        $this->assertSame('203.0.113.5', TrustedProxies::clientIp());
    }

    public function testClientIpBehindLoopbackProxyUsesForwardedClient(): void
    {
        $this->trustProxies('127.0.0.1');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';

        $this->assertSame('198.51.100.7', TrustedProxies::clientIp());
    }

    public function testClientIpTakesRightmostUntrustedHopNotSpoofedFirstEntry(): void
    {
        $this->trustProxies('127.0.0.1,10.0.0.0/8');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 198.51.100.7, 10.0.0.2';

        $this->assertSame('198.51.100.7', TrustedProxies::clientIp());
    }

    public function testClientIpIgnoresCfHeaderUnlessOptedIn(): void
    {
        $this->trustProxies('127.0.0.1');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '6.6.6.6';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';

        $this->assertSame('198.51.100.7', TrustedProxies::clientIp());
    }

    public function testClientIpFallsBackWhenRemoteAddrInvalid(): void
    {
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';

        $this->assertSame('0.0.0.0', TrustedProxies::clientIp());
    }

    public function testClientIpIgnoresXRealIpUnlessOptedIn(): void
    {
        $this->trustProxies('127.0.0.1');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_REAL_IP'] = '198.51.100.9';

        $this->assertSame('127.0.0.1', TrustedProxies::clientIp());
    }

    public function testClientIpUsesXRealIpWhenOptedInAndXffAbsent(): void
    {
        $this->trustProxies('127.0.0.1');
        putenv('TRUST_X_REAL_IP=true');
        $_ENV['TRUST_X_REAL_IP'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_REAL_IP'] = '198.51.100.9';

        $this->assertSame('198.51.100.9', TrustedProxies::clientIp());
    }

    public function testClientIpDoesNotFallBackToXRealIpWhenXffPresentEvenIfOptedIn(): void
    {
        $this->trustProxies('127.0.0.1');
        putenv('TRUST_X_REAL_IP=true');
        $_ENV['TRUST_X_REAL_IP'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '127.0.0.1';
        $_SERVER['HTTP_X_REAL_IP'] = '6.6.6.6';

        $this->assertSame('127.0.0.1', TrustedProxies::clientIp());
    }
}
