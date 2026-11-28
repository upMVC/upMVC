<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Etc\Events;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    protected function setUp(): void
    {
        Events::flush();
    }

    protected function tearDown(): void
    {
        Events::flush();
    }

    public function testListenEmitDeliversPayload(): void
    {
        $seen = null;
        Events::listen('payment.succeeded', function (array $payload) use (&$seen): void {
            $seen = $payload;
        });

        Events::emit('payment.succeeded', ['id' => 42, 'driver' => 'stripe']);

        $this->assertSame(['id' => 42, 'driver' => 'stripe'], $seen);
    }

    public function testEmitWithNoListenersIsNoop(): void
    {
        Events::emit('nothing.here', ['x' => 1]);
        $this->assertTrue(true);
    }

    public function testMultipleListenersRunInOrder(): void
    {
        $order = [];
        Events::listen('demo', function () use (&$order): void {
            $order[] = 'a';
        });
        Events::listen('demo', function () use (&$order): void {
            $order[] = 'b';
        });

        Events::emit('demo');

        $this->assertSame(['a', 'b'], $order);
    }

    public function testFlushClearsListeners(): void
    {
        $called = false;
        Events::listen('x', function () use (&$called): void {
            $called = true;
        });
        Events::flush();
        Events::emit('x');

        $this->assertFalse($called);
    }

    public function testEmptyEventNameIgnored(): void
    {
        $called = false;
        Events::listen('  ', function () use (&$called): void {
            $called = true;
        });
        Events::emit('  ');
        $this->assertFalse($called);
    }
}
