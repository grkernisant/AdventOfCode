<?php

declare(strict_types= 1);
namespace Grk\Data\Structure\Array;

use Grk\Math\Geometry\Direction;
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

    public function getColumnAsString(int $c): ?string
    {
        $c = $this->getColumn($c);
        return ($c !== null)
            ? implode('', $c)
            : null;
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

    public function getMapArray(): array
    {
        return $this->map;
    }

    public function getMapNeighbors(Point2D|int $x, int | bool | null $y = null, bool | null $all = false): mixed
    {
        $_x = $x instanceof Point2D ? $x->getX() : $x;
        $_y = $x instanceof Point2D ? $x->getY() : $y;
        $_all = is_bool($y) ? $y : ($all ?? false);

        if ($this->isOutOfBounds($_x, $_y)) return null;

        $around_p = new Point2D($_x, $_y);
        $offsets = $_all
            ? [
                Direction::OFFSET_NORTH,
                Direction::OFFSET_NORTH_EAST,
                Direction::OFFSET_EAST,
                Direction::OFFSET_SOUTH_EAST,
                Direction::OFFSET_SOUTH,
                Direction::OFFSET_SOUTH_WEST,
                Direction::OFFSET_WEST,
                Direction::OFFSET_NORTH_WEST,
            ] : [
                Direction::OFFSET_NORTH,
                Direction::OFFSET_EAST,
                Direction::OFFSET_SOUTH,
                Direction::OFFSET_WEST,
            ];
        $keys = $_all
            ? [
                Direction::NORTH->value,
                Direction::NORTH_EAST->value,
                Direction::EAST->value,
                Direction::SOUTH_EAST->value,
                Direction::SOUTH->value,
                Direction::SOUTH_WEST->value,
                Direction::WEST->value,
                Direction::NORTH_WEST->value,
            ] : [
                Direction::NORTH->value,
                Direction::EAST->value,
                Direction::SOUTH->value,
                Direction::WEST->value,
            ];
        $values = array_map(fn($o) => $around_p->addVector($o), $offsets);
        $assoc = array_combine($keys, $values)
            |> (function($arr) {
                return array_filter(
                    $arr,
                    fn($n) => (clamp($n->y, 0, $this->rows-1) === $n->y) && (clamp($n->x, 0, $this->cols-1) === $n->x)
                );
            });
        return $assoc;
    }

    public function getRow(int $r): ?array
    {
        if (clamp($r, 0, $this->rows-1) !== $r) return null;
        return $this->map[$r];
    }

    public function getRowAsString(int $r): ?string
    {
        $r = $this->getRow($r);
        return ($r !== null)
            ? implode('', $r)
            : null;
    }

    public function isOutOfBounds(Point2D|int $x, int | bool | null $y = null): bool
    {
        $_x = $x instanceof Point2D ? $x->getX() : $x;
        $_y = $x instanceof Point2D ? $x->getY() : $y;

        if ($_y === null) return true;
        if (clamp($_y, 0, $this->rows-1) !== $_y) return true;
        if (clamp($_x, 0, $this->cols-1) !== $_x) return true;

        return false;
    }

    public function setMap(mixed $value, Point2D|int $x, ?int $y = null): void
    {
        $_x = $x instanceof Point2D ? $x->getX() : $x;
        $_y = $x instanceof Point2D ? $x->getY() : $y;

        if ($this->isOutOfBounds($_x, $_y)) return;

        $this->map[$_y][$_x] = $value;
    }
}