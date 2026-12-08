<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

class Vector2D extends Element2D
{
    public function isOrthogonal(): bool
    {
        return $this->x === 0 || $this->y === 0;
    }

    public function flipX(): Vector2D
    {
        return new Vector2D(-1 * $this->x, $this->y);
    }

    public function flipY(): Vector2D
    {
        return new Vector2D($this->x, -1 * $this->y);
    }

    public function rotate180(): Vector2D
    {
        return new Vector2D(-1 * $this->x, -1 * $this->y);
    }

    public function rotate90AntiClockwise(): Vector2D
    {
        return new Vector2D(-1 * $this->y, $this->x);
    }

    public function rotate90Clockwise(): Vector2D
    {
        return new Vector2D($this->y, -1 * $this->x);
    }

    public function swapXY(): Vector2D
    {
        return new Vector2D($this->y, $this->x);
    }

    public static function from(Element2DInterface $src, Element2DInterface $dst): Vector2D
    {
        return new Vector2D($dst->getX() - $src->getX(), $dst->getY() - $src->getY());
    }

    public static function fromArray(array $arr): Vector2D
    {
        return new Vector2D($arr[0], $arr[1]);
    }
}