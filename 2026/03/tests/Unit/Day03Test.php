<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', 'TEST_MODE');
require_once(__DIR__ . '/../../puzzle03.php');

use Forest;
use PHPUnit\Framework\TestCase;
use function clamp;

class Day03Test extends TestCase
{
    public function getFileInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path, FILE_IGNORE_NEW_LINES);
    }

    public function getStringInput(string $input): array
    {
        return explode("\n", trimIndent($input));
    }

    public function testComputeSquareOfTrees(): void
    {
        $singles = [
            <<<FOREST
                #...#
                .....
                .....
                .....
                #...#
            FOREST,
            <<<FOREST
                .#..#
                .....
                .....
                .#..#
                .....
            FOREST,
            <<<FOREST
                .....
                .....
                .##..
                .##..
                .....
            FOREST,
            <<<FOREST
                #.###
                .##.#
                ##.##
                .#.#.
                .##.#
            FOREST
        ];
        $doubles = [
            <<<FOREST
                #..#
                .##.
                .##.
                #..#
            FOREST,
            <<<FOREST
                #...#
                .....
                ..#.#
                .....
                #.#.#
            FOREST,
            <<<FOREST
                #...#..
                .......
                ..#...#
                .......
                #...#..
                .......
                ..#...#
            FOREST,
            <<<FOREST
                .##..
                .##.#
                .....
                #.##.
                ..##.
            FOREST,
        ];
        $fives = [
            <<<FOREST
                #.#.#
                .....
                #.#.#
                .....
                #.#.#
            FOREST
        ];
        $_30 = [
            <<<FOREST
                #####
                #####
                #####
                #####
                #####
            FOREST
        ];
        $expectedResults = [
            1 => $singles,
            2 => $doubles,
            5 => $fives,
            30 => $_30,
        ];
        foreach ($expectedResults as $nbExpected => $inputs) {
            // echo sprintf("Checking %d with %d inputs", $nbExpected, count($inputs)) . PHP_EOL;
            foreach ($inputs as $input) {
                $in_formatted = $this->getStringInput($input);
                $f = Forest::from($in_formatted);
                $this->assertEquals(
                    $nbExpected,
                    $f->squares_count,
                    \sprintf(
                        "Found %d squares:%s\nin\n%s",
                        $f->squares_count,
                        array_reduce(
                            $f->squares,
                            fn($carry, $item) => \sprintf("%s\n  - %s", $carry, $item->getName()),
                            ""
                        ),
                        implode("\n", $in_formatted)
                    )
                );
            }
        }

        $this->assertTrue(true);
    }
}