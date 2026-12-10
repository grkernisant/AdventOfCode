<?php

declare(strict_types=1);

error_reporting(E_ALL);
require_once __DIR__ . '/../utils.php';

use Grk\Data\Structure\Array\MapTrait;
use Grk\Math\Geometry\Direction;
use Grk\Math\Geometry\Point2D as Point;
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
        Logger::$should_log = $this->debug_mode || self::isTestMode();

        $path = pathinfo($path, PATHINFO_FILENAME);
        $this->parser = new Parser($path);
        Logger::$logger = (string) ($path . '.log');
        if (Logger::$should_log) $this->initLogs(['', 'can-connect', 'tiles', 'output']);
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
        $mb = new Mainboard($this->parser->getInput());
        echo sprintf("Part 1: %d\n", $mb->getPrintablePrice());
    }

    public function loadEnv(): array
    {
        $env_path = sprintf(__DIR__ . "/.env.%s", $this->parser->path);
        return parse_ini_file($env_path, true);
    }

    public function isTestMode(): bool
    {
        return $this->test_mode || (defined('TEST_MODE') && TEST_MODE === self::TEST_MODE);
    }

    private function runTest(): bool
    {
        return self::isTestMode();
    }

    private function setOptions(array $args): void
    {
        $this->options = $args;
        $this->debug_mode = $this->hasOption(static::DEBUG_MODE);
        $this->test_mode = $this->hasOption(static::TEST_MODE);
    }
}

class Mainboard
{
    use MapTrait;

    public const string OBSTRUCTION_GROUP = '/#+/';
    public const string TRACE_GROUP = '/[^#]+/';

    /** @var array<int, array<int, string>> */
    private array $map = [];
    private readonly int $rows;
    private readonly int $cols;

    public function __construct(array $input)
    {
        $this->map = array_map(fn($arr) => str_split($arr), $input);
        $this->rows = count($this->map);
        $this->cols = count($this->map[0]);

        $this->analyse();
    }

    public function __toString(): string
    {
        $output = [];
        foreach(range(0, $this->rows-1) as $r) {
            $output[] = $this->getRowAsString($r);
        }

        return implode("\n", $output);
    }

    private function analyse(): void
    {
        $this->setCorners();
        $this->setPerimeter();
        Logger::$should_log = false;
        $this->setTileByTile();
        Logger::$should_log = true;
        Logger::sudoLog('output', (string) $this);
    }

    private function breakRow(int $r, string $delimiter = self::OBSTRUCTION_GROUP): array
    {
        Logger::log('can-connect', $this->getRowAsString($r), true);
        $result_split = preg_split($delimiter, $this->getRowAsString($r), -1, PREG_SPLIT_OFFSET_CAPTURE);
        if (is_array($result_split) && !empty($result_split)) {
            $result_split = $result_split |> (function($arr) {
                return array_filter($arr, fn($a) => !empty($a[0]));
            })
            |> (fn($arr) => array_values($arr))
            |> (fn($arr) => array_map(fn($a) => (object) ['match' => $a[0], 'offset' => $a[1]], $arr));
        }

        return $result_split ?: [];
    }

    private function breakColumn(int $c, string $delimiter = self::OBSTRUCTION_GROUP): array
    {
        $result_split =  preg_split($delimiter, $this->getColumnAsString($c), -1, PREG_SPLIT_OFFSET_CAPTURE);
        if (is_array($result_split) && !empty($result_split)) {
            return $result_split |> (function($arr) {
                return array_filter($arr, fn($a) => !empty($a[0]));
            })
            |> (fn($arr) => array_values($arr))
            |> (fn($arr) => array_map(fn($a) => (object) ['match' => $a[0], 'offset' => $a[1]], $arr));
        }

        return [];
    }

    /**
     * can a point $p connect in the provided direction $dir
     * $src will overried the current value at point if provided
     * 
     * @return bool
     */
    public function canConnect(Point $p, Direction $dir, Trace | string | null $src = null): bool {
        $_src = $src !== null
            ? $src instanceof Trace ? $src : Trace::from($src)
            : Trace::from($this->getMap($p));

        $n = $this->getMapNeighbors($p, all: true);
        // neighbor exists?
        if (!isset($n[$dir->value])) {
            return $this->canConnectToOutOfBounds($p, $n, $dir, $_src);
        }

        // connecting to ...
        $next_trace = Trace::from((string) $this->getMap($n[$dir->value]));
        return match($next_trace) {
            Trace::DAMAGED => true, // everything connects to damaged
            Trace::OBSTRUCTION => $this->canConnectToObstacle($_src, $dir),
            Trace::HORIZONTAL => $this->canConnectToHorizontal($_src, $dir),
            Trace::VERTICAL => $this->canConnectToVertical($_src, $dir),
            Trace::CORNER_TOP_LEFT => $this->canConnectToCornerTopLeft($_src, $dir),
            Trace::CORNER_TOP_RIGHT => $this->canConnectToCornerTopRight($_src, $dir),
            Trace::CORNER_BOTTOM_RIGHT => $this->canConnectToCornerBottomRight($_src, $dir),
            Trace::CORNER_BOTTOM_LEFT => $this->canConnectToCornerBottomLeft($_src, $dir),
        };
    }

    private function canConnectOrthogonally(Point $p, Trace | string | null $src = null): bool {
        Logger::log('can-connect', sprintf("\n%s %s %s", $p->toKey(), __METHOD__, $src->name ?? $src ?? '(null)'), true);

        $_src = $src !== null
            ? $src instanceof Trace ? $src : Trace::from($src)
            : Trace::from($this->getMap($p));

        $directions = [
            Direction::NORTH,
            Direction::EAST,
            Direction::SOUTH,
            Direction::WEST,
        ];

        $result = array_all($directions, fn($dir) => $this->canConnect($p, $dir, $_src));
        Logger::log('can-connect', sprintf("%s %s %s", $p->toKey(), $_src->name, $result ? 'TRUE' : 'FALSE'), true);
        return $result;
    }

    private function canConnectToCornerBottomLeft(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::hasEdgeOnNorth()),
            Direction::EAST  => in_array($src, Trace::hasEdgeOnEast()),
            Direction::WEST  => in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::connectsToSouth()),
            default => false,
        };
    }

    private function canConnectToCornerBottomRight(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::hasEdgeOnNorth()),
            Direction::EAST  => in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::hasEdgeOnWest()),
            Direction::SOUTH => in_array($src, Trace::connectsToSouth()),
            default => false,
        };
    }

    private function canConnectToCornerTopLeft(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::hasEdgeOnEast()),
            Direction::WEST  => in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::hasEdgeOnSouth()),
            default => false,
        };
    }
 
    private function canConnectToCornerTopRight(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::hasEdgeOnWest()),
            Direction::SOUTH => in_array($src, Trace::hasEdgeOnSouth()),
            default => false,
        };
    }

    private function canConnectToHorizontal(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::hasEdgeOnNorth()) && !in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::hasEdgeOnSouth())&& !in_array($src, Trace::connectsToSouth()),
            default => false,
        };

        return false;
    }

    private function canConnectToObstacle(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::hasEdgeOnNorth()) && !in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::hasEdgeOnEast()) && !in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::hasEdgeOnWest()) && !in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::hasEdgeOnSouth()) && !in_array($src, Trace::connectsToSouth()),
            default => false,
        };
    }

    private function canConnectToOutOfBounds(Point $p, array $neighbors, Direction $dir, Trace $src): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);
        $vector = Direction::getNormalisedVectorFrom($dir);
        $next_p = $p->addVector($vector);

        if (!$this->isOutOfBounds($next_p) || isset($neighbors[$dir->value])) {
            throw new LogicException("Location is not out of bounds!");
        }

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::hasEdgeOnNorth()) && !in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::hasEdgeOnEast()) && !in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::hasEdgeOnWest()) && !in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::hasEdgeOnSouth()) && !in_array($src, Trace::connectsToSouth()),
            default => false,
        };
    }

    private function canConnectToVertical(Trace $src, Direction $dir): bool
    {
        Logger::log('can-connect', sprintf("%s %s %s", $src->name, __METHOD__, $dir->name), true);

        return match($dir) {
            Direction::NORTH => in_array($src, Trace::connectsToNorth()),
            Direction::EAST  => in_array($src, Trace::hasEdgeOnEast()) && !in_array($src, Trace::connectsToEast()),
            Direction::WEST  => in_array($src, Trace::hasEdgeOnWest()) && !in_array($src, Trace::connectsToWest()),
            Direction::SOUTH => in_array($src, Trace::connectsToSouth()),
            default => false,
        };

        return false;
    }

    public function getCols(): int
    {
        return $this->cols;
    }

    public function getDamagedTiles(): array
    {
        $rows = range(0, $this->rows - 1);
        $cols = range(0, $this->cols - 1);
        $damaged = [];
        foreach($rows as $y) {
            foreach($cols as $x) {
                if ($this->map[$y][$x] === Trace::DAMAGED->value) {
                    $p = new Point($x, $y);
                    $damaged[$p->toKey()] = $p;
                }
            }
        }

        return $damaged;
    }

    public function getPrintablePrice(): int
    {
        $item_prices = Trace::prices();
        return array_reduce(
            $this->getPrintableTiles(),
            function($carry, $item) use ($item_prices) {
                $tile = $this->getMap($item);
                if ($tile === null) throw new LogicException(sprintf("404 Missing Tile %s", $item->toKey()));

                $factor = 1 + ($item->getY() + 1000 * $item->getX());
                $carry+= $factor * $item_prices[$tile];

                return $carry;
            },
            '0'
        );
    }

    public function getPrintableTiles(): array
    {
        $assignables = array_map(
            fn($a) => $a->value,
            [...Trace::assignables()]
        );
        $rows = range(0, $this->rows - 1);
        $cols = range(0, $this->cols - 1);
        $printable = [];
        foreach($rows as $y) {
            foreach($cols as $x) {
                if (in_array(haystack: $assignables, needle: $this->map[$y][$x])) {
                    $printable[] = new Point($x, $y); 
                }
            }
        }

        return $printable;
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    /** @return array<int, Trace> */
    public function getTilePossibilities(Point $p): array
    {
        $tile = $this->getMap($p);
        if ($tile === null) throw new LogicException(sprintf("404 - TILE NOT FOUND %s", $p->toKey()));

        $possibilities = array_filter(
            [...Trace::assignables()],
            fn($t) => $this->canConnectOrthogonally($p, $t)
        );

        return $possibilities;
    }

    private function setCorners(): void
    {
        $points = [
            Trace::CORNER_TOP_LEFT->value => new Point(0, 0),
            Trace::CORNER_TOP_RIGHT->value => new Point($this->cols - 1, 0),
            Trace::CORNER_BOTTOM_RIGHT->value => new Point($this->cols - 1, $this->rows - 1),
            Trace::CORNER_BOTTOM_LEFT->value => new Point(0, $this->rows - 1)
        ];

        foreach($points as $trace => $p) {
            if ($this->getMap($p) === Trace::DAMAGED->value) {
                Logger::log('', sprintf("Found %s at %s", $this->getMap($p), $p), true);
                $this->map[$p->y][$p->x] = $trace;
            }
        }
    }

    private function setPerimeter(): void
    {
        $pre_row_version = serialize([
            $this->getRowAsString(0),
            $this->getRowAsString($this->rows-1),
            $this->getColumnAsString(0),
            $this->getColumnAsString($this->cols-1),
        ]);

        $first_row = $this->breakRow(0);
        if (!empty($first_row)) {
            foreach($first_row as $group) {
                $l = strlen($group->match);
                // apply all F possible
                $start_pos = new Point($group->offset, 0);
                if ($group->offset > 0  && $group->match[0] === '.' && $this->canConnectOrthogonally($start_pos, Trace::CORNER_TOP_LEFT)) {
                    $this->setMap(Trace::CORNER_TOP_LEFT->value, $start_pos);
                }

                // apply all 7 possible
                $last_pos = new Point($group->offset + $l - 1, 0);
                if ($group->match[-1] === '.' && $this->canConnectOrthogonally($last_pos, Trace::CORNER_TOP_RIGHT)) {
                    $this->setMap(Trace::CORNER_TOP_RIGHT->value, $last_pos);
                }
            }

            // apply all F-7 possible
            while(preg_match("/(F\.7)/", $this->getRowAsString(0), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1] + 1, 0);
                $this->setMap(Trace::HORIZONTAL->value, $pos);
            }

            // apply all 7. ; .F
            while(preg_match("/(7)\./", $this->getRowAsString(0), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1] + 1, 0);
                $this->setMap(Trace::CORNER_TOP_LEFT->value, $pos);
            }

            while(preg_match("/(\.)F/", $this->getRowAsString(0), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1], 0);
                $this->setMap(Trace::CORNER_TOP_RIGHT->value, $pos);
            }
        }

        $last_row = $this->breakRow($this->rows - 1);
        if (!empty($last_row)) {
            $row_y = $this->rows - 1;
            foreach($last_row as $group) {
                $l = strlen($group->match);
                // apply all L possible
                if ($group->offset > 0  && $group->match[0] === '.') {
                    $start_pos = new Point($group->offset, $row_y);
                    if ($this->canConnectOrthogonally($start_pos, Trace::CORNER_BOTTOM_LEFT)) {
                        $this->setMap(Trace::CORNER_BOTTOM_LEFT->value, $start_pos);
                    }
                }

                // apply all J possible
                $last_pos = new Point($group->offset + $l - 1, $row_y);
                if ($group->match[-1] === '.' && $this->canConnectOrthogonally($last_pos, Trace::CORNER_BOTTOM_RIGHT)) {
                    $this->setMap(Trace::CORNER_BOTTOM_RIGHT->value, $last_pos);
                }
            }

            // apply all L-J possible
            while(preg_match("/(L\.J)/", $this->getRowAsString($row_y), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1] + 1, $row_y);
                $this->setMap(Trace::HORIZONTAL->value, $pos);
            }

            // apply all .L J.
            while(preg_match("/(\.)L/", $this->getRowAsString($row_y), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1], $row_y);
                $this->setMap(Trace::CORNER_BOTTOM_RIGHT->value, $pos);
            }

            while(preg_match("/(J)\./", $this->getRowAsString($row_y), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($matches[1][1] + 1, $row_y);
                $this->setMap(Trace::CORNER_BOTTOM_LEFT->value, $pos);
            }
        }

        $first_col = $this->breakColumn(0);
        if (!empty($first_col)) {
            $col_x = 0;
            foreach($first_col as $group) {
                $l = strlen($group->match);
                // apply all F possible
                if ($group->offset > 0  && $group->match[0] === '.') {
                    $start_pos = new Point($col_x, $group->offset);
                    if ($this->canConnectOrthogonally($start_pos, Trace::CORNER_TOP_LEFT)) {
                        $this->setMap(Trace::CORNER_TOP_LEFT->value, $start_pos);
                    }
                }

                // apply all L possible
                $last_pos = new Point($col_x, $group->offset + $l - 1);
                if ($group->match[-1] === '.' && $this->canConnectOrthogonally($last_pos, Trace::CORNER_BOTTOM_LEFT)) {
                    $this->setMap(Trace::CORNER_BOTTOM_LEFT->value, $last_pos);
                }
            }

            // apply all F|L possible
            while(preg_match("/(F\.L)/", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1] + 1);
                $this->setMap(Trace::VERTICAL->value, $pos);
            }

            // apply all .F L.
            while(preg_match("/(\.)F/", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1]);
                $this->setMap(Trace::CORNER_BOTTOM_LEFT->value, $pos);
            }

            while(preg_match("/(L)\./", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1] + 1);
                $this->setMap(Trace::CORNER_TOP_LEFT->value, $pos);
            }
        }

        $last_col = $this->breakColumn($this->cols - 1);
        if (!empty($last_col)) {
            $col_x = $this->cols - 1;
            foreach($last_col as $group) {
                $l = strlen($group->match);
                // apply all 7 possible
                if ($group->offset > 0  && $group->match[0] === '.') {
                    $start_pos = new Point($col_x, $group->offset);
                    if ($this->canConnectOrthogonally($start_pos, Trace::CORNER_TOP_RIGHT)) {
                        $this->setMap(Trace::CORNER_TOP_RIGHT->value, $start_pos);
                    }
                }

                // apply all J possible
                $last_pos = new Point($col_x, $group->offset + $l - 1);
                if ($group->match[-1] === '.' && $this->canConnectOrthogonally($last_pos, Trace::CORNER_BOTTOM_RIGHT)) {
                    $this->setMap(Trace::CORNER_BOTTOM_RIGHT->value, $last_pos);
                }
            }

            // apply all 7|J possible
            while(preg_match("/(7\.J)/", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1] + 1);
                $this->setMap(Trace::VERTICAL->value, $pos);
            }

            // apply all .7 J.
            while(preg_match("/(\.)7/", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1]);
                $this->setMap(Trace::CORNER_BOTTOM_RIGHT->value, $pos);
            }

            while(preg_match("/(J)\./", $this->getColumnAsString($col_x), $matches, PREG_OFFSET_CAPTURE) && $matches !== null) {
                $pos = new Point($col_x, $matches[1][1] + 1);
                $this->setMap(Trace::CORNER_TOP_RIGHT->value, $pos);
            }
        }

        $post_row_version = serialize([
            $this->getRowAsString(0),
            $this->getRowAsString($this->rows-1),
            $this->getColumnAsString(0),
            $this->getColumnAsString($this->cols-1),
        ]);

        if (strcmp($pre_row_version, $post_row_version) !== 0) {
            $this->setPerimeter();
        }
    }

    private function setTileByTile(): void
    {
        $tiles = $this->getDamagedTiles();
        $pre_run_version = count($tiles);
        Logger::log('tiles', sprintf("There are %d damaged tiles", $pre_run_version), true);
        while (($tile_coords = array_shift($tiles)) !== null) {
            $possibilities = $this->getTilePossibilities($tile_coords);
            if (count($possibilities) === 1) {
                $trace = reset($possibilities);
                $this->setMap($trace->value, $tile_coords);
            }
        }
        $tiles = $this->getDamagedTiles();
        $post_run_version = count($tiles);
        Logger::log('tiles', sprintf("There are %d damaged tiles", $post_run_version), true);
        if ($post_run_version < $pre_run_version) {
            $this->setTileByTile();
        }
    }
}

enum Trace:string
{
    case OBSTRUCTION = '#';
    case DAMAGED = '.';
    case HORIZONTAL = '-';
    case VERTICAL = '|';
    case CORNER_TOP_LEFT='F';
    case CORNER_TOP_RIGHT='7';
    case CORNER_BOTTOM_RIGHT='J';
    case CORNER_BOTTOM_LEFT='L';

    /** @return array<int, Trace> */
    public static function assignables(): array {
        static $assignables = [
            self::HORIZONTAL,
            self::VERTICAL,
            self::CORNER_TOP_LEFT,
            self::CORNER_TOP_RIGHT,
            self::CORNER_BOTTOM_RIGHT,
            self::CORNER_BOTTOM_LEFT,
        ];

        return $assignables;
    }

    public static function prices(): array {
        static $prices = [
            self::VERTICAL->value => 2,
            self::HORIZONTAL->value => 3,
            self::CORNER_TOP_LEFT->value => 5,
            self::CORNER_TOP_RIGHT->value => 7,
            self::CORNER_BOTTOM_LEFT->value => 11,
            self::CORNER_BOTTOM_RIGHT->value => 13
        ];

        return $prices;
    }

    public static function connectsToNorth(): array {
        return [self::DAMAGED, self::VERTICAL, self::CORNER_BOTTOM_LEFT, self::CORNER_BOTTOM_RIGHT];
    }

    public static function connectsToEast(): array {
        return [self::DAMAGED, self::HORIZONTAL, self::CORNER_BOTTOM_LEFT, self::CORNER_TOP_LEFT];
    }

    public static function connectsToSouth(): array {
        return [self::DAMAGED, self::VERTICAL, self::CORNER_TOP_LEFT, self::CORNER_TOP_RIGHT];
    }

    public static function connectsToWest(): array {
        return [self::DAMAGED, self::HORIZONTAL, self::CORNER_TOP_RIGHT, self::CORNER_BOTTOM_RIGHT];
    }

    public static function hasEdgeOnNorth(): array {
        return [self::OBSTRUCTION, self::HORIZONTAL, self::CORNER_TOP_LEFT, self::CORNER_TOP_RIGHT];
    }

    public static function hasEdgeOnEast(): array {
        return [self::OBSTRUCTION, self::VERTICAL, self::CORNER_BOTTOM_RIGHT, self::CORNER_TOP_RIGHT];
    }

    public static function hasEdgeOnSouth(): array {
        return [self::OBSTRUCTION, self::HORIZONTAL, self::CORNER_BOTTOM_RIGHT, self::CORNER_BOTTOM_LEFT];
    }

    public static function hasEdgeOnWest(): array {
        return [self::OBSTRUCTION, self::VERTICAL, self::CORNER_TOP_LEFT, self::CORNER_BOTTOM_LEFT];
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
