<?php

declare(strict_types=1);
error_reporting(E_ALL);
require_once __DIR__ . '/../utils.php';

use Grk\IO\File\Parser;
use Grk\IO\Logger;

class Main
{
    public const string DEFAULT_INPUT = './test';
    public const string DEBUG_MODE = '--debug';
    public const string TEST_MODE = '--test';

    private bool $test_mode = false;
    private bool $debug_mode = false;
    private array $options;

    private Parser $parser;

    public function __construct(array $args)
    {
        $path = $this->getPath($args);
        $this->setOptions($args);
        Logger::$should_log = $this->debug_mode;

        $path = pathinfo($path, PATHINFO_FILENAME);
        $this->parser = new Parser($path);
        Logger::$logger = (string) ($path . '.log');
    }

    private function getPath(array $args): string
    {
        $path = array_filter($args, fn($arg) => strpos($arg, '--') === false);
        return reset($path) ?: static::DEFAULT_INPUT;
    }

    private function hasOption(string $option): bool
    {
        return array_search($option, $this->options) !== false;
    }

    private function initLogs(array $names)
    {
        foreach($names as $log) {
            Logger::log($log, '');
        }
    }

    private function postConstructor(): void {}

    public function run(): void
    {
        $this->postConstructor();
        if ($this->runTest()) return;

        // Main logic here
        $bl = new BarcodeList($this->parser->getInput());
        echo sprintf("Part 1: %d\n", $bl->total_instructions);
        $long = new BarcodeList($bl->zipped());
        echo sprintf("Part 2: %d\n", $long->total_instructions);
    }

    private function runTest(): bool
    {
        return defined('TEST_MODE') && TEST_MODE === 'TEST_MODE';
    }

    private function setOptions(array $args): void
    {
        $this->options = $args;
        $this->debug_mode = $this->hasOption(static::DEBUG_MODE);
        $this->test_mode = $this->hasOption(static::TEST_MODE);
    }
}

class BarcodeList
{
    public int $total_instructions;

    public function __construct(public array $barcodes)
    {
        $this->total_instructions = array_reduce(
            $this->barcodes,
            function($carry, $barcode) {
                $b = new Barcode($barcode);
                $carry+= $b->shortest_sequence;

                return $carry;
            },
            0
        );
    }

    public function zipped(): array
    {
        if (count($this->barcodes) === 1) return $this->barcodes;

        $zipped = implode('', $this->barcodes);
        return [$zipped];
    }
}

class Barcode
{
    private static array $COMPARISON_RESULTS = [];

    public int $shortest_sequence;
    public function __construct(public string $code)
    {
        $this->shortest_sequence = 0;
        $this->findShortSequence();
    }

    private function checkSequenceLength(int $length): bool
    {
        $chunks = $this->splitCodeIntoLength($length);
        return $this->isSequence($chunks);
    }

    public function findShortSequence(): void
    {
        $found = false;
        $l = 1;
        $max_l = strlen($this->code);
        while($l < $max_l && !$found) {
            $found = $this->checkSequenceLength($l);
            if (!$found) $l++;
        }

        $this->shortest_sequence = $found ? $l : $max_l;
    }

    private function isRepeated(string $a, string $b): bool
    {
        if (strlen($a) !== strlen($b)) return false;

        $cache_key = "{$a}_{$b}";
        if (isset(self::$COMPARISON_RESULTS[$cache_key])) return self::$COMPARISON_RESULTS[$cache_key];

        $cmp = $a === $b;
        if ($a === $b) return true;

        $a_contains_wildcard = strpos(haystack: $a, needle: '?');
        $b_contains_wildcard = strpos(haystack: $b, needle: '?');

        if ($a_contains_wildcard === false && $b_contains_wildcard === false) {
            self::$COMPARISON_RESULTS[$cache_key] = $cmp;
            return $cmp;
        }

        $i = 0;
        $l = strlen($a);
        $match = true;
        while ($i < $l && $match) {
            $match = ($a[$i] === $b[$i]) || ($a[$i] === '?') || ('?' === $b[$i]);
            $i++;
        }
        $cmp = $i === $l && $match;
        self::$COMPARISON_RESULTS[$cache_key] = $cmp;

        return $cmp;
    }

    private function isSequence(array $chunks): bool
    {
        $l = count($chunks);
        if ($l < 2) return false;

        $i = 0;
        $check = true;
        while($i < $l-1 && $check) {
            // check all other patterns to $i
            $j = $i + 1;
            while ($j < $l && $check) {
                if ($check = $this->isRepeated($chunks[$i], $chunks[$j])) { $j++; }
            }

            if ($check) { $i++; }
        } 

        return $i === $l-1 && $check;
    }

    /**
     * Summary of splitCodeIntoLength
     * @param int $l
     * @return array<int,string>
     */
    private function splitCodeIntoLength(int $l): array
    {
        $code_length = strlen($this->code);
        $m = $code_length % $l;
        $code_padding = $m > 0 ? str_repeat('?', $l-$m) : '';
        $code_padded = "{$this->code}{$code_padding}";

        return str_split($code_padded, $l);
    }
}

enum BarcodeItem: string {
    case RED = 'r';
    case ORANGE = 'o';
    CASE YELLOW = 'y';
    CASE GREEN = 'g';
    CASE BLUE = 'b';
    CASE VIOLET = 'v';
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
