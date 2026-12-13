<?php

declare(strict_types=1);

namespace Grk\Math\Geometry;

use JsonSerializable;

class Element2D implements Element2DInterface, JsonSerializable
{
    public function __construct(public int $x, public int $y) {}

    public function getX(): int { return $this->x; }
    public function getY(): int { return $this->y; }

    public function __toString(): string
    {
        $classname = static::class;
        return \sprintf("%s(%d,%d)", $classname, $this->x, $this->y);
    }

    public function toKey(string $prefix = ""): string
    {
        return \sprintf("%s(%d,%d)", $prefix, $this->x, $this->y);
    }

    public function jsonSerialize(): mixed
    {
        return (object) ['x' => $this->getX(), 'y' => $this->getY()];
    }

    /**
     * @param array<int, int> $coords
     * @return static
     */
    public static function create(array $coords): static
    {
        return new static(x: $coords[0], y: $coords[1]);
    }

    public static function sortByXY(Element2D $a, Element2D $b): int
    {
        if ($a->y === $b->y) {
            return $a->x <=> $b->x;
        }

        return $a->y <=> $b->y;
    }
}