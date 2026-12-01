<?php

declare(strict_types=1);
namespace Tests\Unit;

use CommonIdList;

\define('TEST_MODE', 'TEST_MODE');
require_once(__DIR__ . '/../../puzzle01.php');

use PHPUnit\Framework\TestCase;

class Day01Test extends TestCase
{
    public function getInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path);
    }

    public function testMostCommons(): void
    {
        $input = $this->getInput('../../test');

        $this->assertTrue(\is_array($input));
        $this->assertEquals(\count($input), 21);

        $common_ids = new CommonIdList($input);

        $expectedInput = [76, 57, 43];
        $result = $common_ids->getMostCommonIDs(3);
        foreach ($expectedInput as $key => $value) {
            $this->assertContains($value, $result);
        }
        $this->assertEquals(186276, $common_ids->getMultiCommonIds($result, 3));

        $expectedInput = [45, 55, 78];
        $result = $common_ids->getLeastCommonIDs(3);
        foreach ($expectedInput as $key => $value) {
            $this->assertContains($value, $result);
        }
        $this->assertEquals(193050, $common_ids->getMultiCommonIds($result, 3));
    }
}