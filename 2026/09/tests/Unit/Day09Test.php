<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle09.php');

use Mainboard;
use Trace;
use Grk\Math\Geometry\Point2D as Point;
use Grk\IO\Logger;
use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day09Test extends TestCase
{
    private static string $LARGER = <<<LARGER
        ..........
        .|.F..|...
        ..|....-..
        ...L.F-..J
        L...#...-.
        .....-...|
        ..7#L..|..
        |.........
        ..||..-.-.
        ..........
    LARGER;

    public function getFileInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path, FILE_IGNORE_NEW_LINES);
    }

    public function getStringInput(string $input): array
    {
        return explode("\n", trimIndent($input));
    }

    public function loadEnv(string $path): array
    {
        return parse_ini_file(__DIR__ . "/$path", true);
    }

    public function testCanParseInput(): void
    {
        $mb = new Mainboard($this->getFileInput('../../test'));
        $this->assertEquals($mb->getCols(), $mb->getRows());
    }

    public function testAssignables(): void
    {
        $assignables = Trace::assignables();
        $this->assertEquals(6, count($assignables));

        $expectedAssignableTrace = [
            Trace::HORIZONTAL,
            Trace::VERTICAL,
            Trace::CORNER_TOP_LEFT,
            Trace::CORNER_TOP_RIGHT,
            Trace::CORNER_BOTTOM_RIGHT,
            Trace::CORNER_BOTTOM_LEFT,
        ];
        foreach($expectedAssignableTrace as $at) {
            $this->assertContains($at, $assignables);
        }
    }

    public function testCanPartiallyRecoverMainboard(): void
    {
        $output = <<<MAINBOARD
            F-7#F7
            L.....
            F..JF.
            L..7..
            F.....
            L-J#LJ
        MAINBOARD;
        $expectedOutput = $this->getStringInput($output) |> (fn($arr) => implode("\n", $arr));
        $mb = new Mainboard($this->getFileInput('../../test'));
        $this->assertEquals($expectedOutput, (string) $mb);
        $this->assertEquals('290521', $mb->getPrintablePrice());
    }

    public function testCanCalculateRecoveryPrice(): void
    {
        $tiny = <<<TINY
            F-7
            |#|
            L-J
        TINY;
        $mb = new Mainboard($this->getStringInput($tiny));
        $this->assertEquals('50104', $mb->getPrintablePrice());

        $largerOutput = <<<LARGER_OUTPUT
            F7F-.....7
            |||F..|L..
            ..||FJL-..
            ...LJF-..J
            L..7#L..-7
            F..JF-.F7|
            |F7#L..|||
            |||F...JLJ
            ||||..---7
            LJLJL----J
        LARGER_OUTPUT;
        $expectedLargerOutput = $this->getStringInput($largerOutput) |> (fn($arr) => implode("\n", $arr));
        $mb = new Mainboard($this->getStringInput(self::$LARGER));
        $this->assertEquals($expectedLargerOutput, (string) $mb);
        $this->assertEquals('1853455', $mb->getPrintablePrice());
    }

    public function testFindsDamagedTilesRegions(): void
    {
        $mb = new Mainboard($this->getFileInput('../../test'));
        $mb->solve();
        $regions_count = $mb->getRegionsCount();
        $this->assertEquals(1, count($regions_count));
        $this->assertEquals(17, $regions_count[0]);
    }

    public function testFindSingleCircuit(): void
    {
        $mb = new Mainboard($this->getFileInput('../../test'));
        $mb->solve();
        $this->assertTrue($mb->validateOneCircuitPath());
        $this->assertEquals(662985, $mb->getPrintablePrice());
    }

    public function testFindLargerSingleCircuit(): void
    {
        $mb = new Mainboard($this->getStringInput(self::$LARGER));
        $mb->solve();
        $this->assertTrue($mb->validateOneCircuitPath());
        $this->assertEquals(2663193, $mb->getPrintablePrice());
    }
}