<?php

declare(strict_types=1);
namespace Tests\Unit;

use ButtonSequence;

\define('TEST_MODE', '--test');
require_once(__DIR__ . '/../../puzzle05.php');

use FancyMikroboelgeovn;
use FancyAction;
use FancyButton;
use FancyExplorer;
use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day05Test extends TestCase
{
    public function getFileInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path, FILE_IGNORE_NEW_LINES);
    }

    public function getStringInput(string $input): array
    {
        return explode("\n", trimIndent($input));
    }

    public function testCanParseInput()
    {
        $input = $this->getFileInput('../../test');
        $fm = FancyMikroboelgeovn::from($input);
        $this->assertEquals(6, \count($fm->buttons));

        foreach ($fm->buttons as $index => $button) {
            $this->assertInstanceOf(FancyButton::class, $button);

            match($index) {
                0 => $this->assertEquals(FancyAction::APPEND_DIGIT, $button->fancy_action),
                1 => $this->assertEquals(FancyAction::MULTI_NUM, $button->fancy_action),
                2 => $this->assertEquals(FancyAction::DIV_NUM, $button->fancy_action),
                3 => $this->assertEquals(FancyAction::SWAP_DIGITS, $button->fancy_action),
                4 => $this->assertEquals(FancyAction::OCT, $button->fancy_action),
                5 => $this->assertEquals(FancyAction::BKSP, $button->fancy_action),
            };

            match($index) {
                0 => $this->assertEquals(9, $button->operands[0]),
                1 => $this->assertEquals(9, $button->operands[0]),
                2 => $this->assertEquals(2, $button->operands[0]),
                3 => $this->assertEquals("1_9", \sprintf("%d_%d", $button->operands[0], $button->operands[1])),
                default => $this->assertTrue(true),
            };
        }
    }

    public function testCanAppendToDisplay()
    {
        $fm = FancyMikroboelgeovn::from(['[3]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("3", $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("33", $fm->getDisplay());
    }

    public function testCanMultiplyDisplay()
    {
        $fm = FancyMikroboelgeovn::from(['[*11]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("0", $fm->getDisplay());

        $fm->setDisplay("123");
        $fm->pressButton(0);
        $this->assertEquals("1353", $fm->getDisplay());
    }

    public function testCanDivideDisplay()
    {
        $fm = FancyMikroboelgeovn::from(['[/7]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("118");
        $fm->pressButton(0);
        $this->assertEquals("16", $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("2", $fm->getDisplay());
    }

    public function testCanSwapDigiOnDisplay()
    {
        $fm = FancyMikroboelgeovn::from(['[1->8]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("101");
        $fm->pressButton(0);
        $this->assertEquals("808", $fm->getDisplay());
    }

    public function testCanConvertToOctal()
    {
        $fm = FancyMikroboelgeovn::from(['[oct]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("123");
        $fm->pressButton(0);
        $this->assertEquals("173", $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("255", $fm->getDisplay());
    }

    public function testCanBackspace()
    {
        $fm = FancyMikroboelgeovn::from(['[bksp]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("26");
        $fm->pressButton(0);
        $this->assertEquals("2", $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("0", $fm->getDisplay());
    }

    public function testGetValidStartButtons(): void
    {
        $input = $this->getFileInput('../../test');
        $fm = FancyMikroboelgeovn::from($input);
        $valid_start_buttons = $fm->getValidStartButtons();
        $this->assertEquals(1, count($valid_start_buttons));
        $this->assertEquals(FancyAction::APPEND_DIGIT, $valid_start_buttons[0]->fancy_action);
        $this->assertEquals(9, $valid_start_buttons[0]->operands[0]);
    }

    public function testCanGenerateButtonSequences(): void
    {
        $input = $this->getFileInput('../../test');
        $fm = FancyMikroboelgeovn::from($input);
        $this->assertEquals(6, \count($fm->buttons));
        $combinations = [];
        /** @var ButtonSequence $combi */
        foreach($fm->buildButtonCombinations(3) as $combi) {
            $combinations[] = $combi->getName();
        }
        // with 1 [9], buttons and 2 extra presses
        // we should have 1 * 6 ^ 2 = 36 Button sequences
        $this->assertEquals(36, \count($combinations));
    }

    public function testCanFindAllReachableNumbersWithin3Presses(): void
    {
        $input = $this->getFileInput('../../test');
        $fm = FancyMikroboelgeovn::from($input);
        $fm->findReachableNumbersWithin(3);
        $this->assertEquals(4268, $fm->getReachableNumbersSum());
    }

    public function testOverflowDoesNothing(): void
    {
        $fm = FancyMikroboelgeovn::from(['[*2]']);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("4096");
        $fm->pressButton(0);
        $this->assertEquals("8192", $fm->getDisplay());
        $fm->pressButton(0);
        $this->assertEquals("8192", $fm->getDisplay());

        $fm = FancyMikroboelgeovn::from(['[*2]'], 5);
        $this->assertEquals(1, $fm->buttons_count);
        $this->assertEquals(FancyMikroboelgeovn::DISPLAY_INIT, $fm->getDisplay());
        $fm->setDisplay("4096");
        // does not go to 131072
        $expectedResults = ["8192", "16384", "32768", "65536", "65536"];
        foreach ($expectedResults as $expected) {
            $fm->pressButton(0);
            $this->assertEquals($expected, $fm->getDisplay());
        }
    }

    public function testCanFindAllDigitsToDisplay(): void
    {
        $input = $this->getFileInput('../../test-explore');
        $fm = FancyMikroboelgeovn::from($input);
        $this->assertEquals(6, \count($fm->buttons));
        $fe = new FancyExplorer($fm);
        $fe->explore();
        $this->assertEquals(35332647, $fe->getAllDigitsSum());
    }
}