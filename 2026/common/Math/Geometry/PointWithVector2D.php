<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

class PointWithVector2D
{
    public function __construct(public Point2D $origin, public Vector2D $direction) {}

    public function __toString(): string
    {
        return \sprintf("PointWithVector2D %s -> %s", (string) $this->origin, (string) $this->direction);
    }

    public function toKey(string $prefix = ""): string
    {
        return trim(\sprintf(
            "%s %s -> %s",
            $prefix,
            $this->origin->toKey(),
            $this->direction->toKey()
        ));
    }
}