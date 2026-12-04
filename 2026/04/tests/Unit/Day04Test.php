<?php

declare(strict_types=1);
namespace Tests\Unit;

\define('TEST_MODE', 'TEST_MODE');
require_once(__DIR__ . '/../../puzzle04.php');

use Barcode;
use BarcodeList;
use PHPUnit\Framework\TestCase;

use function trimIndent;

class Day04Test extends TestCase
{
    public function getFileInput(string $path): array
    {
        return \file(\dirname(__FILE__) . '/' . $path, FILE_IGNORE_NEW_LINES);
    }

    public function getStringInput(string $input): array
    {
        return explode("\n", trimIndent($input));
    }

    public function testCanFindShortestBarCodes(): void
    {
        $expectedResults = [
            'rgbrgbrgbr' => 3,
            '?rv' => 2,
            'o??v???y' => 5,
            '??bg?v??' => 4,
            '??b?????' => 1,
            '???' => 1
        ];
        foreach($expectedResults as $key => $value) {
            $b = new Barcode($key);
            $this->assertEquals(
                $value,
                $b->shortest_sequence,
                \sprintf(
                    "Expected that %s had a short sequence of %d, but found %d",
                    $key,
                    $value,
                    $b->shortest_sequence
                )
            );
        }

        $bl = new BarcodeList($this->getFileInput('../../test'));
        $this->assertEquals(16, $bl->total_instructions);
    }

    public function testCanParseLongBarCode(): void
    {
        $input = <<<BARCODE
            rro??
            ?g
            ?g???
            ??r?????
            ??g?
            ??
            yy?v?o
            ???v
            b?g??
            ?y??v?or
            ????r?o
            ??
            ?????
            ?r??v?r
        BARCODE;
        $singleLine = 'rro???g?g?????r???????g???yy?v?o???vb?g???y??v?or????r?o????????r??v?r';

        $bl = new BarcodeList($this->getStringInput($input));
        $this->assertEquals($singleLine, $bl->zipped()[0]);

        $long = new BarcodeList($bl->zipped());
        $this->assertEquals(16, $long->total_instructions);
    }
}