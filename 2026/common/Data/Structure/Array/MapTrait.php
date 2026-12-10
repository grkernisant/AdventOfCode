<?php

declare(strict_types= 1);
namespace Grk\Data\Structure\Array;

use Grk\Math\Geometry\Point2D;

use function clamp;

trait MapTrait {
    use SortedByTrait;

    public function getColumn(int $c): ?array
    {
        if (clamp($c, 0, $this->cols-1) !== $c) return null;

        $column = array_map(
            fn($r) => $this->map[$r][$c],
            range(0, $this->rows-1)
        );
        return $column;
    }

    public function getMap(Point2D|int $x, ?int $y = null): mixed
    {
        $_x = $x instanceof Point2D ? $x->getX() : $x;
        $_y = $x instanceof Point2D ? $x->getY() : $y;

        if ($_y === null) return null;
        if (clamp($_y, 0, $this->rows-1) !== $_y) return null;
        if (clamp($_x, 0, $this->cols-1) !== $_x) return null;

        return $this->map[$_y][$_x];
    }

    public function getRow(int $r): ?array
    {
        if (clamp($r, 0, $this->rows-1) !== $r) return null;
        return $this->map[$r];
    }
}