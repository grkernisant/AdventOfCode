<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

use Grk\Data\Structure\Array\SortedByTrait;

class Point2D extends Element2D
{
    use SortedByTrait;

    public function addVector(Element2DInterface|array $e): Point2D
    {
        $offset_x = \is_array($e) ? $e[0] : $e->getX();
        $offset_y = \is_array($e) ? $e[1] : $e->getY();

        return new Point2D(
            $this->getX() + $offset_x,
            $this->getY() + $offset_y
        );
    }

    public static function from(string $to_key): ?Point2D
    {
        if (preg_match('/\((\d+),(\d+)\)/', $to_key, $matches)) {
            return new Point2D((int) $matches[1], (int) $matches[2]);
        }

        return null;
    } 
}