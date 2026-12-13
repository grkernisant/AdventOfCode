<?php

declare(strict_types=1);
namespace Grk\IO\Event;

use JsonSerializable;

class Event implements JsonSerializable
{
    protected static string $EVENT_TYPE = 'Event';

    public function __construct(public mixed $data = []) {}

    final public function getEventType(): string
    {
        return static::$EVENT_TYPE;
    }

    final public function getData(): mixed
    {
        return $this->data;
    }

    public function jsonSerialize(): mixed
    {
        return (object) ['event_type' => $this->getEventType(), 'data' => $this->getData()];
    }
}