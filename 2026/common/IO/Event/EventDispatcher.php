<?php

declare(strict_types=1);
namespace Grk\IO\Event;

use Grk\Io\Logger;

class EventDispatcher implements EventDispatcherInterface
{
    private static array $listeners = [];

    public static function broadcast(Event $event): void
    {
        Logger::log('', json_encode(['method' => __METHOD__, 'message' => 'Event fired', 'event' => $event]), true);
        if (!isset(self::$listeners[$event->getEventType()])) return;

        foreach(self::$listeners[$event->getEventType()] as $callable) {
            call_user_func($callable, $event);
        }
    }

    public static function clear(): void
    {
        self::$listeners = [];
    }

    public static function getListeners(?string $name = null): ?array
    {
        if ($name === null) return self::$listeners;

        return self::$listeners[$name] ?? null;
    }

    public static function register(string $event_type, mixed $callable): void
    {
        if (is_callable($callable)) {
            if(!isset(self::$listeners[$event_type])) self::$listeners[$event_type] = [];

            self::$listeners[$event_type][] = $callable;
        }
    }
}