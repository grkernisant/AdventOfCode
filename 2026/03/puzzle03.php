<?php

declare(strict_types=1);
error_reporting(E_ALL);
require_once __DIR__ . '/../utils.php';

use Grk\Array\MapTrait;
use Grk\Array\SortedByTrait;
use Grk\IO\File\Parser;
use Grk\IO\Logger;
use Grk\Math\Geometry\Point2D as Point;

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
        $f = Forest::from($this->parser->getInput());
        echo sprintf("Part 1: %d\n", $f->squares_count);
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

class Forest
{
    use MapTrait, SortedByTrait;

    public int $cols;
    public int $rows;

    public array $squares;
    public int $squares_count;
    public array $trees;
    public int $tree_count;

    private function __construct(
        public array $map
    ) {
        $this->rows = count($this->map);
        $this->cols = count($this->map[0]);
        $this->squares = [];
        $this->squares_count = 0;
        $this->trees = [];
        $this->tree_count = 0;

        $this->parse();
    }

    private function countSquares(): void
    {
        if ($this->cols < 2 || $this->rows < 2)  return;

        foreach (range(0, $this->rows-2) as $y) {
            $row = $this->getTreePositionsOnRow($y);
            if (count($row) > 1) {
                usort($row, [get_class($this), 'sortByX']);
                // find square top and check
                $l = count($row);
                for ($p_start = 0; $p_start < $l - 1; $p_start++) {
                    $tl = $row[$p_start];
                    for($p_end = $p_start + 1; $p_end < $l; $p_end++) {
                        $tr = $row[$p_end];
                        $sq_tree = $this->foundTreeAt($tl, $tr);
                        if ($sq_tree !== null) {
                            $this->squares[$sq_tree->getName()] = $sq_tree;
                        }
                    }
                }
            }
        }

        $this->squares_count = count($this->squares);
    }

    private function countTrees(): void
    {
        foreach(range(0, $this->rows-1) as $y) {
            $line = array_filter(
                $this->map[$y],
                fn($t) => $t === ForestElement::Tree->value
            );
            foreach($line as $x => $tree) {
                $this->trees[] = new Point($x, $y);
            }
        }

        $this->tree_count = count($this->trees);
    }

    private function getTreePositionsOnColumn(int $c): array
    {
        if (clamp($c, min: 0, max: $this->cols - 1) !== $c) return [];

        return array_filter(
            $this->trees,
            fn($t) => $t->y === $c
        );
    }

    private function getTreePositionsOnRow(int $r): array
    {
        if (clamp($r, min: 0, max: $this->rows - 1) !== $r) return [];

        return array_filter(
            $this->trees,
            fn($t) => $t->y === $r
        );
    }

    private function foundTreeAt(Point $tl, Point $tr): ?SquareOfTrees
    {
        if ($tl->y !== $tr->y) return null;
        if ($tr->x < $tl->x) return null;

        $d = $tr->x - $tl->x;
        $bl = new Point($tl->x, $tl->y + $d);
        $br = new Point($tr->x, $tr->y + $d);

        // check for a tree at all points
        /** @var array<int, Point> */
        $coords = array_filter(
            array_map(fn(Point $p) => $this->getMap($p), [$tl, $tr, $br, $bl]),
            fn($e) => $e === ForestElement::Tree->value
        );

        return count($coords) === 4
            ? new SquareOfTrees(tl: $tl, tr: $tr, br: $br, bl: $bl)
            : null;
    }

    private function parse(): void
    {
        $this->countTrees();
        $this->countSquares();
    }

    /**
     * @param array<int,string> $lines
     * @return Forest
     */
    public static function from(array $lines): Forest
    {
        $grid = array_map(fn($line) => str_split($line), $lines);
        return new Forest($grid);
    }
}

class SquareOfTrees
{
    public function __construct(
        public Point $tl,
        public Point $tr,
        public Point $br,
        public Point $bl,
    ) {}

    public function __toString(): string
    {
        return sprintf(
            "SquareOfTrees(tl: %s, tr: %s, br: %s, bl: %s)",
            (string) $this->tl,
            (string) $this->tr,
            (string) $this->br,
            (string) $this->bl,
        );
    }

    public function getName(): string
    {
        return sprintf(
            "%s-%s-%s-%s",
            $this->tl->toKey(),
            $this->tr->toKey(),
            $this->br->toKey(),
            $this->bl->toKey(),
        );
    }
}

enum ForestElement: string
{
    case Tree = '#';
    case Groud = '.';
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
