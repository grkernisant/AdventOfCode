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
}