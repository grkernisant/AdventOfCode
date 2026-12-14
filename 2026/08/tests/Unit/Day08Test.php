<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle08.php');

use PasswordParser;
use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day08Test extends TestCase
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

    public function testCanGeneratePassword(): void
    {
        $pp = PasswordParser::from($this->getFileInput('../../test'));
        $this->assertEquals("dceacbed", $pp->getPassword());
    }

    public function testCanComputeRequiredSteps(): void
    {
        $pp = PasswordParser::from($this->getFileInput('../../test'));
        $this->assertEquals(12, $pp->getRequiredSteps(68));
    }

    public function testCanComputeRequiredStepsWithPadding(): void
    {
        $pp = PasswordParser::from($this->getFileInput('../../test'));
        $pp->setWithPadding(true);
        $this->assertEquals(PasswordParser::MIN_REQUIRED_STEPS_WITH_PADDING, $pp->getRequiredSteps(100000000000060));
    }

    public function testCanComputePasswordWithPadding(): void
    {
        $pp = PasswordParser::from($this->getFileInput('../../test'));
        $pp->setWithPadding(true);
        $this->assertEquals('edebcaac', $pp->getPassword());
    }
}