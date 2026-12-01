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
        //** array<int> */
        $commonIdList = new CommonIdList($this->parser->getInput());
        $most_common_ids = $commonIdList->getMostCommonIDs(3);
        $least_common_ids = $commonIdList->getLeastCommonIDs(3);
        echo sprintf("Part 1: %d\n", $commonIdList->getMultiCommonIds($most_common_ids, 3)), PHP_EOL;
        echo sprintf("Part 2: %d\n", $commonIdList->getMultiCommonIds($least_common_ids, 3)), PHP_EOL;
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

class CommonIdList
{
    /** @var array<int> */
    private array $common_ids;

    public function __construct(array $common_ids)
    {
        $this->common_ids = array_map(fn($item) => (int) $item, $common_ids);
    }

    /** @return array<int> */
    public function getCommonIDs(int $count = 3): array
    {
        $nums = array_map(fn($item) => (int) $item, $this->common_ids);
        $counts = array_count_values($nums);
        arsort($counts);
        return $counts;
    }

    /** @return array<int> */
    public function getLeastCommonIDs(int $count = 3): array
    {
        $counts = $this->getCommonIDs($count);
        $size = count($counts);
        return $count < $size
            ? array_slice(array_keys($counts), -1 * $count)
            : array_keys($counts);
    }

    /** @return array<int> */
    public function getMostCommonIDs(int $count = 3): array
    {
        $counts = $this->getCommonIDs($count);
        $size = count($counts);
        $limit = min($count, $size);
        return array_slice(array_keys($counts), 0, $limit);
    }

    public function getMultiCommonIds(array $list, int $count = 3): int
    {
        return array_reduce($list, fn($carry, $item) => $carry * $item, 1);
    }
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
