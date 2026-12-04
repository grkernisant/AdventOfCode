<?php

declare(strict_types= 1);

namespace Grk\Math\Geometry;

interface Element2DInterface
{
    public function getX(): int;
    public function getY(): int;

    public function __toString(): string;

    public function toKey(string $prefix = ""): string;
}