<?php

declare(strict_types=1);

namespace App\Etc;

/**
 * Micro sync pub/sub — kernel contract for pack ↔ host decoupling (2.8).
 *
 * Frozen API:
 *   Events::listen(string $event, callable $listener): void
 *   Events::emit(string $event, array $payload = []): void
 *   Events::flush(): void
 *
 * NOT in contract (do not add “just a little”):
 *   priority, wildcards, async/queues, Event objects, history, bus middleware.
 *
 * Listeners are process-local; register once in providers/boot, not per request.
 * Legacy App\Etc\Events\EventDispatcher is separate and is not the pack surface.
 */
final class Events
{
    /** @var array<string, list<callable>> */
    private static array $listeners = [];

    public static function listen(string $event, callable $listener): void
    {
        $event = trim($event);
        if ($event === '') {
            return;
        }

        self::$listeners[$event][] = $listener;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function emit(string $event, array $payload = []): void
    {
        $event = trim($event);
        if ($event === '' || !isset(self::$listeners[$event])) {
            return;
        }

        foreach (self::$listeners[$event] as $listener) {
            $listener($payload);
        }
    }

    public static function flush(): void
    {
        self::$listeners = [];
    }
}
