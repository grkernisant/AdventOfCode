<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

class Vector2D extends Element2D
{
    public function isOrthogonal(): bool
    {
        return $this->x === 0 || $this->y === 0;
    }

    public function rotate90Clockwise(): Vector2D
    {
        return new Vector2D($this->y, -1 * $this->x);
    }

    public static function from(Element2DInterface $src, Element2DInterface $dst): Vector2D
    {
        return new Vector2D($dst->getX() - $src->getX(), $dst->getY() - $src->getY());
    }
}