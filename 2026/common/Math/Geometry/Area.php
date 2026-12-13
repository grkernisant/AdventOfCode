<?php

declare(strict_types=1);

namespace Grk\Math\Geometry;

use InvalidParameterException;
use JsonSerializable;

class Area implements JsonSerializable
{
    public Point2D $tr;
    public Point2D $bl;

    public function __construct(public Point2D $tl, public Point2D $br)
    {
        $min_x = min($this->tl->x, $this->br->x);
        if ($min_x !== $this->tl->x) throw new InvalidParameterException(sprintf(
            "Area: Bottom Right x (%d) cannot be lesser than Top Left (%d)",
            $this->br->x,
            $this->tl->x,
        ));

        $max_y = max($this->tl->y, $this->br->y);
        if ($max_y !== $this->br->y) throw new InvalidParameterException(sprintf(
            "Area: Bottom Right y (%d) cannot be lesser than Top Left (%d)",
            $this->br->y,
            $this->tl->y,
        ));

        $this->tr = new Point2D($this->br->x, $this->tl->y);
        $this->bl = new Point2D($this->tl->x, $this->br->y);
    }

    public function addVector(Element2DInterface|array $e): Area
    {
        $tl = $this->tl->addVector($e);
        $br = $this->br->addVector($e);

        return new Area($tl, $br);
    }

    public function contains(Point2D|int $x, ?int $y = null): bool
    {
        $_x = $x instanceof Point2D ? $x->getX() : $x;
        $_y = $x instanceof Point2D ? $x->getY() : $y;

        if (clamp($_x, $this->tl->x, $this->br->x) !== $_x) return false;
        if (clamp($_y, $this->tl->y, $this->br->y) !== $_y) return false;

        return true;
    }

    public function getBottomLeft(): int { return $this->bl; }
    public function getBottomRight(): int { return $this->br; }
    public function getTopLeft(): int { return $this->tl; }
    public function getTopRight(): int { return $this->tr; }

    public function __toString(): string
    {
        $classname = static::class;
        return $this->toKey($classname);
    }

    public function toKey(string $prefix = ""): string
    {
        return \sprintf(
            "%s(tl: %s, tr: %s, br: %s, bl: %s)",
            $prefix,
            $this->tl->toKey(),
            $this->tr->toKey(),
            $this->br->toKey(),
            $this->bl->toKey(),
        );
    }

    public function getArea(): int
    {
        return $this->getWidth() * $this->getHeight();
    }

    public function getHeight(): int
    {
        return ($this->br->y - $this->tl->y);
    }

    public function getWidth(): int
    {
        return ($this->br->x - $this->tl->x);
    }

    public function jsonSerialize(): mixed
    {
        return (object) [
            'tl' => $this->tl->jsonSerialize(),
            'tr' => $this->tr->jsonSerialize(),
            'br' => $this->br->jsonSerialize(),
            'bl' => $this->bl->jsonSerialize(),
        ];
    }

    /**
     * @param array<int, int> $coords
     * @return static
     */
    public static function create(array $coords): static
    {
        return new static(tl: $coords[0], br: $coords[1]);
    }

    public static function sortByXY(Area $a, Area $b): int
    {
        if ($a->tl->y === $b->tl->y) {
            return $a->tl->x <=> $b->tl->x;
        }

        return $a->tl->y <=> $b->tl->y;
    }
}