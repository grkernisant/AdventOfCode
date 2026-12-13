<?php

declare(strict_types=1);
namespace Grk\IO\Event;

Interface BroadcastableInterface
{
    public function dispatch(Event $event): void;
}