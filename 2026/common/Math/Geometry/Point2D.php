<?php

declare(strict_types=1);
namespace Grk\Math\Geometry;

use Grk\Data\Structure\Array\SortedByTrait;

class Point2D extends Element2D
{
    use SortedByTrait;

    public function addVector(Vector2D $vector): Point2D
    {
        return new Point2D(
            $this->getX() + $vector->getX(),
            $this->getY() + $vector->getY()
        );
    }
}