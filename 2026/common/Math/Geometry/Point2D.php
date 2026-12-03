<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

use Grk\Array\SortedByTrait;

class Point2D
{
    use SortedByTrait;

    public function __construct(public int $x, public int $y) {}

    public function getX(): int { return $this->x; }
    public function getY(): int { return $this->y; }

    public function __toString(): string
    {
        return \sprintf("Point2D(%d,%d)", $this->x, $this->y);
    }

    public function toKey(string $prefix = ""): string
    {
        return \sprintf("%s(%d,%d)", $prefix, $this->x, $this->y);
    }
}