<?php

declare(strict_types=1);
namespace Grk\IO\Event;

Interface EventDispatcherInterface
{
    /** @return array<int, string> */
    public static function broadcast(Event $event): void;
    public static function register(string $event_type, mixed $callable): void;
}