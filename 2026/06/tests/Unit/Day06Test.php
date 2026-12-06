<?php

declare(strict_types=1);
namespace Tests\Unit;

use AirfieldLightSystem;
use Connection;
use Light;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle06.php');

use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day06Test extends TestCase
{
    public function getFileInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path, FILE_IGNORE_NEW_LINES);
    }

    public function getStringInput(string $input): array
    {
        return explode("\n", trimIndent($input));
    }

    public function testCanParseAirfield(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'));
        $this->assertEquals(9, $als->nb_lights);
        $this->assertEquals(3, $als->rows);
        $this->assertEquals(3, $als->cols);
    }
    public function testCanFind4Corners(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'));
        $this->assertEquals(4, \count($als->corners));
    }

    public function testCanFindCenterLight(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'));
        $this->assertEquals(6, $als->getCenterLightId());
    }
}