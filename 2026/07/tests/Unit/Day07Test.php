<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle07.php');

use Dispatcher;
use InstructionsParser;
use InstructionsRunner;
use InstructionType;
use ItemStatus;
use Location;
use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day07Test extends TestCase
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

    public function testCanParseInput(): void
    {
        $parsed = InstructionsParser::parse($this->getFileInput('../../test'));
        $this->assertEquals(8, count($parsed));
    }

    public function testCanParseInstructions(): void
    {
        $parsed = InstructionsParser::parse($this->getFileInput('../../test'));
        $ir = new InstructionsRunner($parsed);
        $this->assertEquals(8, count($ir->getInstructions()));

        $this->assertEquals(3, count($ir->getInstructions(ItemStatus::READY)));
        $this->assertEquals(5, count($ir->getInstructions(ItemStatus::PENDING)));

        $this->assertEquals(3, count($ir->getInstructions(InstructionType::LOCATION_ABSOLUTE)));
        $this->assertEquals(3, count($ir->getInstructions(InstructionType::LOCATION_RELATIVE)));
        $this->assertEquals(2, count($ir->getInstructions(InstructionType::LOCATION_BETWEEN)));
    }

    public function testAbsolutesHaveNoDependencies(): void
    {
        $parsed = InstructionsParser::parse($this->getFileInput('../../test'));
        $ir = new InstructionsRunner($parsed);

        $depends = [];
        $absolutes = $ir->getInstructions(InstructionType::LOCATION_ABSOLUTE);
        foreach($absolutes as $a) {
            $depends[] = count($a->getParsed()->getDependsOn());
        }
        $this->assertTrue(array_all($depends, fn($nb) => $nb === 0));
    }

    public function testRegistersEventListeners(): void
    {
        $parsed = InstructionsParser::parse($this->getFileInput('../../test'));
        $ir = new InstructionsRunner($parsed);
        $this->assertEquals(13, count(Dispatcher::getListeners('LocationDataReadyEvent')));

        $classes = [];
        foreach(Dispatcher::getListeners('LocationDataReadyEvent') as $l) {
            $classes[] = get_class($l[0]);
        }

        // Absolute Instructions do not have onLocationDataReady method
        $stats = array_count_values($classes);
        $this->assertFalse(isset($stats['AbsoluteLocationInstruction']));
        $this->assertEquals(8, $stats['Location']);
        $this->assertEquals(3, $stats['RelativeLocationInstruction']);
        $this->assertEquals(2, $stats['BetweenLocationInstruction']);
    }

    public function testFindShovelPosition(): void
    {
        $parsed = InstructionsParser::parse($this->getFileInput('../../test'));
        $ir = new InstructionsRunner($parsed);
        $ir->run();
        $this->assertEquals("10185,13797", trim(Location::get('SHOVEL')->getPosition()?->toKey() ?? "", '()'));
    }
}