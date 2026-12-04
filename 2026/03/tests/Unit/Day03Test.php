<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', 'TEST_MODE');
require_once(__DIR__ . '/../../puzzle03.php');

use Forest;
use SearchSquareType;
use PHPUnit\Framework\TestCase;

use function trimIndent;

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
            foreach ($inputs as $input) {
                $in_formatted = $this->getStringInput($input);
                $f = Forest::from($in_formatted);
                $this->assertEquals(
                    $nbExpected,
                    $f->getSquaresOrthoCount(),
                    \sprintf(
                        "Found %d squares:%s\nin\n%s",
                        $f->getSquaresOrthoCount(),
                        array_reduce(
                            $f->getSquaresOrtho(),
                            fn($carry, $item) => \sprintf("%s\n  - %s", $carry, $item->getName()),
                            ""
                        ),
                        implode("\n", $in_formatted)
                    )
                );
            }
        }
    }

    public function testComputeSquareOfTreesWithAngles(): void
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
                .#...
                ....#
                .....
                #....
                ...#.
            FOREST,
            <<<FOREST
                ..#..
                .....
                #...#
                .....
                ..#..
            FOREST,
            <<<FOREST
                ....#..
                .......
                #......
                .......
                ......#
                .......
                ..#....
            FOREST
        ];
        $fives = [
            <<<FOREST
                #.###
                .##.#
                ##.##
                .#.#.
                .##.#
            FOREST
        ];
        $sixes = [
            <<<FOREST
                #..#..#
                .......
                .......
                #..#..#
                .......
                .......
                #..#..#
            FOREST,
            <<<FOREST
                ..#....
                ....#..
                .#....#
                ...#...
                #....#.
                ..#....
                ....#..
            FOREST,
        ];
        $_196 = [
            <<<FOREST
                #######
                #######
                #######
                #######
                #######
                #######
                #######
            FOREST
        ];
        $expectedResults = [
            1 => $singles,
            6 => $sixes,
            5 => $fives,
            196 => $_196,
        ];
        foreach ($expectedResults as $nbExpected => $inputs) {
            foreach ($inputs as $input) {
                $in_formatted = $this->getStringInput($input);
                $f = Forest::from($in_formatted, SearchSquareType::ALL);
                $this->assertEquals(
                    $nbExpected,
                    $f->getSquaresCount(),
                    \sprintf(
                        "Found %d squares:%s\nin\n%s",
                        $f->getSquaresCount(),
                        array_reduce(
                            $f->getSquares(),
                            fn($carry, $item) => \sprintf("%s\n  - %s", $carry, $item->getName()),
                            ""
                        ),
                        implode("\n", $in_formatted)
                    )
                );
            }
        }
    }

    public function testCanSwitchSearchSquareType(): void
    {
        $singles = [
            <<<FOREST
                .#...
                ....#
                .....
                #....
                ...#.
            FOREST,
            <<<FOREST
                ..#..
                .....
                #...#
                .....
                ..#..
            FOREST,
            <<<FOREST
                ....#..
                .......
                #......
                .......
                ......#
                .......
                ..#....
            FOREST
        ];
        $sixes = [
            <<<FOREST
                #..#..#
                .......
                .......
                #..#..#
                .......
                .......
                #..#..#
            FOREST,
        ];
        $expectedResults = [
            1 => $singles,
            6 => $sixes,
        ];
        foreach ($expectedResults as $nbExpected => $inputs) {
            foreach ($inputs as $input) {
                $in_formatted = $this->getStringInput($input);
                $f = Forest::from($in_formatted);
                $this->assertEquals(
                    $nbExpected - 1,
                    $f->getSquaresOrthoCount(),
                    \sprintf(
                        "Found %d squares:%s\nin\n%s",
                        $f->getSquaresOrthoCount(),
                        array_reduce(
                            $f->getSquaresOrtho(),
                            fn($carry, $item) => \sprintf("%s\n  - %s", $carry, $item->getName()),
                            ""
                        ),
                        implode("\n", $in_formatted)
                    )
                );

                $f->setSearchSquareType(SearchSquareType::AT_ANGLE);
                $this->assertEquals(
                    $nbExpected,
                    $f->getSquaresCount(),
                    \sprintf(
                        "Found %d squares:%s\nin\n%s",
                        $f->getSquaresCount(),
                        array_reduce(
                            $f->getSquares(),
                            fn($carry, $item) => \sprintf("%s\n  - %s", $carry, $item->getName()),
                            ""
                        ),
                        implode("\n", $in_formatted)
                    )
                );
            }
        }
    }
}