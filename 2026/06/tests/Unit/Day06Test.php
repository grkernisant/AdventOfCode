<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle06.php');

use AirfieldLightSystem;
use Reference;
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

    public function loadEnv(string $path): array
    {
        return parse_ini_file(__DIR__ . "/$path", true);
    }
    /* public function testCanParseAirfield(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'), $this->loadEnv('../../.env.test'));
        $this->assertEquals(9, $als->nb_lights);
        $this->assertEquals(3, $als->rows);
        $this->assertEquals(3, $als->cols);
    }

    public function testCanFind4Corners(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'), $this->loadEnv('../../.env.test'));
        $this->assertEquals(4, \count($als->corners));
    }

    public function testCanFindCenterLight(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'), $this->loadEnv('../../.env.test'));
        $this->assertEquals(6, $als->getCenterLightId());
    }*/

    public function testCanLoadCoordinates(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../test'), $this->loadEnv('../../.env.test'));
        $this->assertEquals("11,20", trim($als->getLightCoords("1", Reference::GRID)->toKey(), '()'));
        $this->assertEquals("10,22", trim($als->getLightCoords("2", Reference::GRID)->toKey(), '()'));
        $this->assertEquals("12,20", trim($als->getLightCoords("3", Reference::GRID)->toKey(), '()'));

        $expectedVectors = [
            'v12' => '(-1,2)',
            'v13' => '(1,0)',
            'v23' => '(2,-2)',
        ];
        foreach($als->getVectors() as $key => $vector) {
            $this->assertEquals($expectedVectors[$key], $als->getVector($key)->toKey());
        }

        $this->assertEquals("12,22", trim($als->getLightCoords("7", Reference::GRID)->toKey(), '()'));
    }

    public function testCanLoadProdCoordinates(): void
    {
        $als = new AirfieldLightSystem($this->getFileInput('../../input'), $this->loadEnv('../../.env.input'));
        $this->assertEquals("47,30", trim($als->getLightCoords("1", Reference::GRID)->toKey(), '()'));
        $this->assertEquals("29,59", trim($als->getLightCoords("2", Reference::GRID)->toKey(), '()'));
        $this->assertEquals("56,35", trim($als->getLightCoords("3", Reference::GRID)->toKey(), '()'));

        $expectedVectors = [
            'v12' => '(-18,29)',
            'v13' => '(9,5)',
            'v23' => '(27,-24)',
        ];
        foreach($als->getVectors() as $key => $vector) {
            $this->assertEquals($expectedVectors[$key], $als->getVector($key)->toKey());
        }
    }
}