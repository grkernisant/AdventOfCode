<?php

declare(strict_types= 1);
namespace Grk\Data\Structure\Array;

trait SortedByTrait
{
    public static function sortByX(mixed $a, mixed $b): int
    {
        $_a = $a->x ?? $a;
        $_b = $b->x ?? $b;
        return $_a <=> $_b;
    }

    public static function sortByY(mixed $a, mixed $b): int
    {
        $_a = $a->y ?? $a;
        $_b = $b->y ?? $b;
        return $_a <=> $_b;
    }
}