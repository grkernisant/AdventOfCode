<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('memory_limit', '4G');
require_once __DIR__ . '/../utils.php';

use Grk\Data\Structure\Array\MapTrait;
use Grk\Data\Structure\Array\SortedByTrait;
use Grk\IO\File\Parser;
use Grk\IO\Logger;
use Grk\Math\Geometry\Point2D as Point;
use Grk\Math\Geometry\PointWithVector2D as PointWithVector;
use Grk\Math\Geometry\Vector2D as Vector;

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
        echo sprintf("Part 1: %d\n", $f->getSquaresCount());
        $f->setSearchSquareType(SearchSquareType::AT_ANGLE);
        echo sprintf("Part 2: %d\n", $f->getSquaresCount());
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

    private static array $VECTOR_CACHE = [];

    public int $cols;
    public int $rows;

    public array $squares_ortho;
    public array $squares_angled;
    public array $trees;
    public int $trees_count;
    public bool $trees_counted;

    private function __construct(
        public array $map,
        public SearchSquareType $search_square_type = SearchSquareType::ORTHOGONAL,
    ) {
        $this->rows = count($this->map);
        $this->cols = count($this->map[0]);
        $this->reset();
        $this->parse();
    }

    private function addPointWithVectorToCache(PointWithVector $pwb): bool
    {
        if (!$this->hasPointWithVectorInCache($pwb)) {
            self::$VECTOR_CACHE[$pwb->toKey()] = true;
            return true;
        }

        return false;
    }

    private function clearPointWithVectorCache(): void {
        self::$VECTOR_CACHE = [];
    }

    private function countSquaresOrtho(): void
    {
        if ($this->cols < 2 || $this->rows < 2)  return;
        if ($this->trees_count < 4) return;

        $this->resetSquaresOrtho();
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
                        $sq_tree = $this->findSquareOfTreesAt($tl, $tr);
                        if ($sq_tree !== null) {
                            $this->squares_ortho[$sq_tree->getName()] = $sq_tree;
                        }
                    }
                }
            }
        }
    }

    private function countSquaresAtAngle(): void
    {
        if ($this->cols < 2 || $this->rows < 2)  return;
        if ($this->trees_count < 4) return;

        $this->clearPointWithVectorCache();
        $this->resetSquaresAngled();
        // from every tree get a vector to another and rotate 3 times...
        foreach($this->trees as $src_tree) {
            $src_tree_key = $src_tree->toKey();
            foreach($this->trees as $dst_tree) {
                if ($dst_tree->toKey() === $src_tree_key) continue;

                $origin_vector = Vector::from($src_tree, $dst_tree);
                $sq_tree = $this->findAngledSquareOfTreesAt($src_tree, $origin_vector);
                if ($sq_tree !== null) {
                    $this->squares_angled[$sq_tree->getName()] = $sq_tree;
                }
            }
        }
    }

    private function countTrees(): void
    {
        $this->resetTrees();
        foreach(range(0, $this->rows-1) as $y) {
            $line = array_filter(
                $this->map[$y],
                fn($t) => $t === ForestElement::Tree->value
            );
            foreach($line as $x => $tree) {
                $this->trees[] = new Point($x, $y);
            }
        }

        $this->trees_count = count($this->trees);
        $this->trees_counted = true;
    }

    private function findAngledSquareOfTreesAt(Point $p, Vector $v): ?SquareOfTrees
    {
        //perf: do not count orthogonal view here
        if ($v->isOrthogonal()) return null;

        $pwv = new PointWithVector(origin: $p, direction: $v);
        if (!$this->addPointWithVectorToCache($pwv)) return null;

        $square_coords = [$p];
        foreach(range(1, 3) as $index) {
            $square_coords[$index] = $square_coords[$index-1]->addVector($v);
            $v = $v->rotate90Clockwise();
            $pwv = new PointWithVector(origin: $square_coords[$index], direction: $v);
            if (!$this->addPointWithVectorToCache($pwv)) break;
        }
        if (count($square_coords) < 4) return null;

        // check for a tree at all points
        /** @var array<int, Point> */
        $coords = array_filter(
            array_map(fn(Point $p) => $this->getMap($p), $square_coords),
            fn($e) => $e === ForestElement::Tree->value
        );

        return count($coords) === 4
            ? SquareOfTrees::from($square_coords)
            : null;
    }

    private function findSquareOfTreesAt(Point $tl, Point $tr): ?SquareOfTrees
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

    public function getSquares(): array
    {
        return [... $this->squares_angled, ... $this->squares_ortho];
    }

    public function getSquaresAngled(): array
    {
        return $this->squares_angled;
    }

    public function getSquaresAngledCount(): int
    {
        return count($this->squares_angled);
    }

    public function getSquaresCount(): int
    {
        return $this->getSquaresAngledCount() + $this->getSquaresOrthoCount();
    }

    public function getSquaresOrtho(): array
    {
        return $this->squares_ortho;
    }

    public function getSquaresOrthoCount(): int
    {
        return count($this->squares_ortho);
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

    private function hasPointWithVectorInCache(PointWithVector $pwv): bool
    {
        $cache_key = $pwv->toKey();
        return isset(self::$VECTOR_CACHE[$cache_key]);
    }

    private function parse(): void
    {
        if (!$this->trees_counted) $this->countTrees();

        if ($this->search_square_type === SearchSquareType::ORTHOGONAL || $this->search_square_type === SearchSquareType::ALL) {
            $this->countSquaresOrtho();
        }

        if ($this->search_square_type === SearchSquareType::AT_ANGLE || $this->search_square_type === SearchSquareType::ALL) {
            $this->countSquaresAtAngle();
        }
    }

    private function reset(): void
    {
        $this->resetTrees();
        $this->resetSquares();
    }

    private function resetSquares(): void
    {
        $this->resetSquaresAngled();
        $this->resetSquaresOrtho();
    }

    private function resetSquaresAngled(): void
    {
        $this->squares_angled = [];
    }

    private function resetSquaresOrtho(): void
    {
        $this->squares_ortho = [];
    }

    private function resetTrees(): void
    {
        $this->trees = [];
        $this->trees_count = 0;
        $this->trees_counted = false;
    }

    public function setSearchSquareType(SearchSquareType $sst): void
    {
        if ($this->search_square_type !== $sst) {
            $this->search_square_type = $sst;
            $this->parse();
        }
    }

    /**
     * @param array<int,string> $lines
     * @return Forest
     */
    public static function from(
        array $lines,
        SearchSquareType $sst = SearchSquareType::ORTHOGONAL,
    ): Forest {
        $grid = array_map(fn($line) => str_split($line), $lines);
        return new Forest($grid, $sst);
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

    /**
     * Summary of from
     * @param array<int, Point> $points
     * @return null | SquareOfTrees
     */
    public static function from(array $points): ?SquareOfTrees
    {
        if (count($points) !== 4) return null;

        $ordered = [... $points];
        $sequence = [... $points];
        usort($ordered, [get_class($ordered[0]), 'sortByX']);
        while ($sequence[0]->toKey() !== $ordered[0]->toKey()) {
            $seq = array_shift($sequence);
            array_push($sequence, $seq);
        }
        return new SquareOfTrees(
            tl: $sequence[0],
            tr: $sequence[1],
            br: $sequence[2],
            bl: $sequence[3],
        );
    }
}

enum ForestElement: string
{
    case Tree = '#';
    case Groud = '.';
}

enum SearchSquareType {
    case ALL;
    case AT_ANGLE;
    case ORTHOGONAL;
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
