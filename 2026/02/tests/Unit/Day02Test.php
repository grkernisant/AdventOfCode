<?php

declare(strict_types=1);
namespace Tests\Unit;

use Robot;

\define('TEST_MODE', 'TEST_MODE');
require_once(__DIR__ . '/../../puzzle02.php');

use PHPUnit\Framework\TestCase;

class Day02Test extends TestCase
{
    public function getInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path);
    }

    public function testCalculateDistance(): void
    {
        $expectedResults = [
            'roygbv' => 11,
            'vbgyor' => 30,
            'vvvvvv' => 35,
        ];
        foreach ($expectedResults as $input => $expected) {
            $robot = new Robot($input);
            $distance = $robot->calculateDistance();
            $this->assertEquals(
                $expected,
                $distance,
                \sprintf('calculateDistance(%s) %d != %d', $input, $expected, $distance)
            );
        }
    }

    public function testFurtherDistance(): void
    {
        $expectedResults = [
            'rybryb' => (object) ['distance' => 32, 'program' => 'rrbbyy'],
            'vrvbvg' => (object) ['distance' => 33, 'program' => 'rvvvbg'],
            'groovyyoyo' => (object) ['distance' => 55, 'program' => ''],
            'roygbvroygbvroygbv' => (object) ['distance' => 103, 'program' => ''],
        ];
        foreach ($expectedResults as $input => $expected) {
            $robot = new Robot($input);
            $distance = $robot->longuestDistance();
            $this->assertEquals(
                $expected->distance,
                $distance,
                \sprintf('longuestDistance(%s) %d != %d', $input, $expected->distance, $distance)
            );
        }
    }
}