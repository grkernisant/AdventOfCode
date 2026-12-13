<?php

declare(strict_types= 1);

# >>> autoclass map
require_once __DIR__ . '/common/Data/Structure/Array/SortedByTrait.php';
require_once __DIR__ . '/common/IO/Event/EventDispatcherInterface.php';
require_once __DIR__ . '/common/Math/Geometry/Element2DInterface.php';
require_once __DIR__ . '/common/Data/Structure/Array/MapTrait.php';
require_once __DIR__ . '/common/Data/Structure/Hash/HashTrieStorage.php';
require_once __DIR__ . '/common/IO/Console/ColoredOutput.php';
require_once __DIR__ . '/common/IO/Event/BroadcastableInterface.php';
require_once __DIR__ . '/common/IO/Event/Event.php';
require_once __DIR__ . '/common/IO/Event/EventDispatcher.php';
require_once __DIR__ . '/common/IO/File/Parser.php';
require_once __DIR__ . '/common/IO/Logger.php';
require_once __DIR__ . '/common/Math/Geometry/Area.php';
require_once __DIR__ . '/common/Math/Geometry/Direction.php';
require_once __DIR__ . '/common/Math/Geometry/Element2D.php';
require_once __DIR__ . '/common/Math/Geometry/Point2D.php';
require_once __DIR__ . '/common/Math/Geometry/PointWithVector2D.php';
require_once __DIR__ . '/common/Math/Geometry/Vector2D.php';
# <<< autoclass map

if (!function_exists('clamp')) {
    function clamp(mixed $value, mixed $min, mixed $max): mixed {
        if ($min > $max) {
            throw new Exception(sprintf(
                "min (%s) cannot be greater than max(%s)",
                (string) $min,
                (string) $max
            ));
        }

        return min(max($min, $value), $max);
    }
}

if (!function_exists("trimIndent")) {
    function trimIndent(string $value): string {
        // align endings
        $value_sanitised = str_replace(["\r\n", "\r"], "\n", $value);
        $value_splitted = explode("\n", $value_sanitised);
        $value_filtered = [... $value_splitted];
        // remove empty lines
        while(trim(reset($value_filtered)) === "") {
            array_shift($value_filtered);
        }
        while(trim(end($value_filtered)) === "") {
            array_pop($value_filtered);
        }
        $min_indent = array_reduce($value_filtered, function($carry, $curr) {
            $d = strlen($curr) - strlen(ltrim($curr));
            $carry = min($carry, $d);
            return $carry;
        }, strlen(implode("\n", $value_filtered)));
        $content_arr = array_map(fn($item) => substr(rtrim($item), $min_indent), $value_filtered);

        return implode("\n", $content_arr);
    }
}