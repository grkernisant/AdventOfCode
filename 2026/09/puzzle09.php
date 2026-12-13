<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('memory_limit', '4G');
set_time_limit(45);

require_once __DIR__ . '/../utils.php';

use Grk\Data\Structure\Array\MapTrait;
use Grk\Math\Geometry\Area;
use Grk\Math\Geometry\Direction;
use Grk\Math\Geometry\Point2D as Point;
use Grk\Math\Geometry\Vector2D as Vector;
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
        if (Logger::$should_log) $this->initLogs(['can-connect', 'tiles', 'output', 'regions']);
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

        $mb->solve();
        echo sprintf("Part 2: %d\n", $mb->getPrintablePrice());
        echo $mb, "\n";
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
    private ?Area $area = null;
    private array $char_stats = [];
    private readonly int $potential_tiles_count;
    private bool $single_circuit_trace = false;
    private array $map_neighbors_cache = [];
    private array $can_connect_cache = [];


    /** @var array<int, Region> */
    private array $regions = [];

    public function __construct(array $input)
    {
        $this->map = array_map(fn($arr) => str_split($arr), $input);
        $this->rows = count($this->map);
        $this->cols = count($this->map[0]);

        if (!($this instanceof MainboardChild)) {
            $this->stats();
            $nb_obstructions = $this->char_stats[Trace::OBSTRUCTION->value] ?? 0;
            $this->potential_tiles_count = ($this->cols * $this->rows) - $nb_obstructions;
            $this->analyse();
            Logger::log('output', "{$this}\n\n", true);
        }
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
        $was_on = Logger::toggleIf(true);
        $this->setTileByTile();
        if ($was_on) Logger::toggleIf(false);
    }

    private function breakRow(int $r, string $delimiter = self::OBSTRUCTION_GROUP): array
    {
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
        $spec = match($dir) {
            Direction::NORTH => [0, -1, 1, 4],
            Direction::EAST  => [1, 0, 2, 8],
            Direction::SOUTH => [0, 1, 4, 1],
            Direction::WEST  => [-1, 0, 8, 2],
            default => null,
        };
        if ($spec === null) return false;

        $src_val = $src !== null
            ? ($src instanceof Trace ? $src->value : $src)
            : $this->map[$p->y][$p->x];

        [$dx, $dy, $my_bit, $opp_bit] = $spec;
        $nx = $p->x + $dx;
        $ny = $p->y + $dy;
        $dst_val = ($nx < 0 || $nx >= $this->cols || $ny < 0 || $ny >= $this->rows)
            ? null
            : $this->map[$ny][$nx];

        if ($dst_val === '.') {
            $result = true;
        } elseif ($dst_val === null || $dst_val === '#') {
            $result = $src_val !== '.' && ((Trace::maskFromChar($src_val) & $my_bit) === 0);
        } else {
            $dst_has = (Trace::maskFromChar($dst_val) & $opp_bit) !== 0;
            $result = $src_val === '.'
                ? $dst_has
                : ((Trace::maskFromChar($src_val) & $my_bit) !== 0) === $dst_has;
        }

        if (Logger::$should_log) {
            Logger::log('can-connect', sprintf("%s %s %s => %s", $p->toKey(), $dir->name, $src_val, $result ? 'TRUE' : 'FALSE'), true);
        }
        return $result;
    }

    public function canConnectCacheKey(Point $p, Direction $dir, Trace $src, Trace $dst): string
    {
        return sprintf("canConnect%s[%s,%s]", $p->toKey("{$dir->name}@"), $src->value, $dst->value);
    }

    public function canConnectOrthogonally(Point $p, Trace | string | null $src = null): bool {
        $x = $p->x;
        $y = $p->y;
        $src_val = $src !== null
            ? ($src instanceof Trace ? $src->value : $src)
            : $this->map[$y][$x];
        $src_mask = Trace::maskFromChar($src_val);
        $src_is_damaged = ($src_val === '.');

        $result = true;
        foreach ([[0, -1, 1, 4], [1, 0, 2, 8], [0, 1, 4, 1], [-1, 0, 8, 2]] as [$dx, $dy, $my_bit, $opp_bit]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            $dst_val = ($nx < 0 || $nx >= $this->cols || $ny < 0 || $ny >= $this->rows)
                ? null
                : $this->map[$ny][$nx];

            if ($dst_val === '.') continue;
            if ($dst_val === null || $dst_val === '#') {
                if ($src_is_damaged || ($src_mask & $my_bit) !== 0) {
                    $result = false;
                    break;
                }
            } else {
                $dst_has = (Trace::maskFromChar($dst_val) & $opp_bit) !== 0;
                if ($src_is_damaged ? !$dst_has : (($src_mask & $my_bit) !== 0) !== $dst_has) {
                    $result = false;
                    break;
                }
            }
        }

        if (Logger::$should_log) {
            Logger::log('can-connect', sprintf("%s %s %s", $p->toKey(), $src_val, $result ? 'TRUE' : 'FALSE'), true);
        }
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
            $n_value = isset($neighbors[$dir->value])
                ? sprintf("[%s]", $neighbors[$dir->value])
                : '';
            throw new LogicException("Location ({$next_p->toKey()}{$n_value}) is not out of bounds!");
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

    private function findDamagedTileRegions(): void
    {
        $damaged = $this->getDamagedTiles();
        if (!empty($damaged)) {
            $visited = [];
            $regions = [];
            $offsets = [
                Direction::OFFSET_NORTH,
                Direction::OFFSET_EAST,
                Direction::OFFSET_SOUTH,
                Direction::OFFSET_WEST
            ];

            // group damage tiles by regions
            foreach ($damaged as $start_key => $start_point) {
                if (isset($visited[$start_key])) continue;

                $visited[$start_key] = true;
                $queue = [$start_point];
                $head = 0;
                $region = [];

                while ($head < count($queue)) {
                    $current_point = $queue[$head++];
                    $region[] = $current_point;
                    foreach ($offsets as [$delta_x, $delta_y]) {
                        $neighbor_x = $current_point->x + $delta_x;
                        $neighbor_y = $current_point->y + $delta_y;
                        $neighbor_key = "($neighbor_x,$neighbor_y)";
                        if (isset($damaged[$neighbor_key]) && !isset($visited[$neighbor_key])) {
                            $visited[$neighbor_key] = true;
                            $queue[] = $damaged[$neighbor_key];
                        }
                    }
                }

                usort($region, [Point::class, 'sortByXY']);
                $regions[] = $region;
            }
            Logger::log('regions', sprintf("There are %d regions", count($regions)), true);
            $accesses = [];
            $bounds = [];
            $possibilities = [];

            foreach($regions as $n => $points) {
                if (count($points) === 1) {
                    throw new LogicException(sprintf("There should not be a region with a single damaged tile %s", reset($points)->toKey()));
                }

                $bounds[$n] = (object) ['min_x' => null, 'min_y' => null, 'max_x' => null, 'max_y' => null];
                $possibilities[$n] = [];
                foreach($points as $p) {
                    $possibilities[$n][] = (object) [
                        'point' => $p,
                        'possibilities' => $this->getTilePossibilities($p)
                    ];

                    if ($bounds[$n]->min_x === null) {
                        $bounds[$n]->min_x = $p->x;
                        $bounds[$n]->min_y = $p->y;
                        $bounds[$n]->max_x = $p->x;
                        $bounds[$n]->max_y = $p->y;
                        continue;
                    }

                    $bounds[$n]->min_x = min($bounds[$n]->min_x, $p->x);
                    $bounds[$n]->min_y = min($bounds[$n]->min_y, $p->y);
                    $bounds[$n]->max_x = max($bounds[$n]->max_x, $p->x);
                    $bounds[$n]->max_y = max($bounds[$n]->max_y, $p->y);
                }
                usort($possibilities[$n], function($a, $b) {
                    $count_a = count($a->possibilities);
                    $count_b = count($b->possibilities);
                    if ($count_a !== $count_b) { return $count_a <=> $count_b; }

                    return Point::sortByXY($a->point, $b->point);
                });

                $perimeter = array_filter(
                    $points,
                    fn($p) => in_array($p->x, [$bounds[$n]->min_x, $bounds[$n]->max_x]) || in_array($p->y, [$bounds[$n]->min_y, $bounds[$n]->max_y])
                );
                $accesses[$n] = array_reduce(
                    $perimeter,
                    function($carry, $item) use($bounds, $n) {
                        $neighbors = $this->getMapNeighborsFromCache($item);
                        if ($item->x === $bounds[$n]->min_x && isset($neighbors['w'])) {
                            $external = Trace::from($this->getMap($neighbors['w']));
                            if (in_array($external, Trace::connectsToEast())) {
                                $carry[Direction::WEST->value][] = $item;
                            }
                        }

                        if ($item->x === $bounds[$n]->max_x && isset($neighbors['e'])) {
                            $external = Trace::from($this->getMap($neighbors['e']));
                            if (in_array($external, Trace::connectsToWest())) {
                                $carry[Direction::EAST->value][] = $item;
                            }
                        }

                        if ($item->y === $bounds[$n]->min_y && isset($neighbors['n'])) {
                            $external = Trace::from((string) $this->getMap($neighbors['n']));
                            if (in_array($external, Trace::connectsToSouth())) {
                                $carry[Direction::NORTH->value][] = $item;
                            }
                        }

                        if ($item->y === $bounds[$n]->max_y && isset($neighbors['s']) && isset($neighbors['s'])) {
                            $external = Trace::from($this->getMap($neighbors['s']));
                            if (in_array($external, Trace::connectsToNorth())) {
                                $carry[Direction::SOUTH->value][] = $item;
                            }
                        }

                        return $carry;
                    },
                    [
                        Direction::NORTH->value => [],
                        Direction::EAST->value => [],
                        Direction::SOUTH->value => [],
                        Direction::WEST->value => [],
                    ]
                );
            }

            foreach($regions as $n => $points) {
                $input = [];
                $range_y = range(
                    clamp($bounds[$n]->min_y-1, 0, $bounds[$n]->min_y),
                    clamp($bounds[$n]->max_y+1, $bounds[$n]->max_y, $this->rows - 1)
                );
                $range_x = range(
                    clamp($bounds[$n]->min_x-1, 0, $bounds[$n]->min_x),
                    clamp($bounds[$n]->max_x+1, $bounds[$n]->max_x, $this->cols - 1)
                );
                $origin = new Point(x: reset($range_x), y: reset($range_y));
                $bound_min = new Point($bounds[$n]->min_x, $bounds[$n]->min_y);
                $bound_max = new Point($bounds[$n]->max_x, $bounds[$n]->max_y);
                $area = new Area(tl: $bound_min, br: $bound_max);
                $nb_char = count($range_x);
                foreach($range_y as $r) {
                    $row = $this->getRowAsString($r);
                    $input[] = substr($row, $origin->x, $nb_char);
                }

                $this->regions[] = new Region(
                    origin: $origin,
                    area: $area,
                    points: $points,
                    possibilities: $possibilities[$n],
                    access_points: $accesses[$n],
                    initial_input: $input
                );
            }
        }
    }

    public function getArea(): ?Area
    {
        return $this->area;
    }

    public function getCols(): int
    {
        return $this->cols;
    }

    public function getDamagedTiles(?array $points = null): array
    {
        $damaged = [];
        if (!empty($points)) {
            $self = $this;
            $damaged = array_reduce(
                $points,
                function($carry, $item) use ($self) {
                    if ($self->getMap($item) === Trace::DAMAGED->value) {
                        $carry[$item->toKey()] = $item;
                    }
                    return $carry;
                },
                []
            );

            return $damaged;
        }

        $rows = range(0, $this->rows - 1);
        $cols = range(0, $this->cols - 1);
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

    public function getExplorerStartingPoint(): mixed
    {
        $valid_start = [...Trace::assignables()]
            |> (fn($arr) => array_map(fn($a) => str_replace('|', '\|', $a->value), $arr))
            |> (fn($arr) => implode('|', $arr))
            |> (fn($str) => sprintf('/(%s)/', $str));

        $range = range(0, $this->rows - 1);
        foreach($range as $p) {
            $perimeter = [
                $this->getRowAsString($p),
                $this->getColumnAsString($this->cols - 1 - $p),
                $this->getRowAsString($this->rows - 1 - $p),
                $this->getColumnAsString($p),
            ];

            $i = 0;
            while(($text = array_shift($perimeter)) !== null) {
                if (preg_match($valid_start, $text, $matches, PREG_OFFSET_CAPTURE)) {
                    $trace = Trace::from($matches[1][0]);
                    $dir = null;
                    if (in_array($trace, Trace::connectsToEast())) $dir = Direction::EAST;
                    elseif(in_array($trace, Trace::connectsToSouth())) $dir = Direction::SOUTH;
                    elseif(in_array($trace, Trace::connectsToWest())) $dir = Direction::WEST;
                    elseif(in_array($trace, Trace::connectsToNorth())) $dir = Direction::NORTH;

                    if ($dir === null) {
                        throw new LogicException("Trace {$trace->value} should connect towards a direction");
                    }

                    if ($i === 0) {
                        // from top edge row
                        return (object) ['point' => new Point($matches[1][1], $p), 'dir' => $dir];
                    } elseif ($i === 1) {
                        // from last column
                        return (object) ['point' => new Point($this->cols - 1 - $p, $matches[1][1]), 'dir' => $dir];
                    } elseif ($i === 2) {
                        // from bottom row
                        return (object) ['point' => new Point($matches[1][1], $this->rows - 1 - $p), 'dir' => $dir];
                    } else {
                        // from left edge column
                        return (object) ['point' => new Point($p, $matches[1][1]), 'dir' => $dir];
                    }
                }

                $i++;
            }
        }
    }

    public function getMapNeighborsFromCache(Point|int $x, int | bool | null $y = null, bool | null $all = false): mixed
    {
        $_x = $x instanceof Point ? $x->getX() : $x;
        $_y = $x instanceof Point ? $x->getY() : $y;
        $_all = is_bool($y) ? $y : ($all ?? false);

        $cache_key = sprintf("(%d,%d,%b)", $_x, $_y, $_all);
        if(isset($this->map_neighbors_cache[$cache_key])) return $this->map_neighbors_cache[$cache_key];

        $this->map_neighbors_cache[$cache_key] = $this->getMapNeighbors($_x, $_y, $_all);
        return $this->map_neighbors_cache[$cache_key];
    }

    public function getPotentialTilesCount(): int
    {
        return $this->potential_tiles_count;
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
            0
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

    public function getRegionsCount(): array
    {
        return array_map(fn($r) => count($r->getPoints()), $this->regions);
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    public function getSingleCircuitTrace(): bool
    {
        return $this->single_circuit_trace;
    }

    private function getSingleCiruitPathMoves(ExplorationMode $exploration_mode): array
    {
        $start_pos = $this->getExplorerStartingPoint();
        $trace_explorer = new TraceExplorer(
            parent: $this,
            position: $start_pos->point,
            direction: $start_pos->dir,
            exploration_mode: $exploration_mode
        );
        $moves = $trace_explorer->move();

        return $moves;
    }

    public function getStats(): array
    {
        return $this->char_stats;
    }

    public function hasDamagedTiles(): bool
    {
        return array_any($this->map, function($row) {
            $str = implode('', $row);
            return strpos(haystack: $str, needle: Trace::DAMAGED->value) !== false;
        });
    }

    /** @return array<int, Trace> */
    public function getTilePossibilities(Point $p): array
    {
        $x = $p->x;
        $y = $p->y;
        if ($x < 0 || $x >= $this->cols || $y < 0 || $y >= $this->rows) {
            throw new LogicException(sprintf("404 - TILE NOT FOUND %s", $p->toKey()));
        }

        $constrained = 0;
        $required = 0;
        foreach ([[0, -1, 1, 4], [1, 0, 2, 8], [0, 1, 4, 1], [-1, 0, 8, 2]] as [$dx, $dy, $my_bit, $opp_bit]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            $dst_val = ($nx < 0 || $nx >= $this->cols || $ny < 0 || $ny >= $this->rows)
                ? null
                : $this->map[$ny][$nx];
            if ($dst_val === '.') continue;
            $constrained |= $my_bit;
            if ($dst_val !== null && $dst_val !== '#' && (Trace::maskFromChar($dst_val) & $opp_bit) !== 0) {
                $required |= $my_bit;
            }
        }

        $possibilities = [];
        foreach (Trace::assignables() as $t) {
            if ((Trace::maskFromChar($t->value) & $constrained) === $required) {
                $possibilities[] = $t;
            }
        }

        return $possibilities;
    }

    /**
     * @deprecated cartesian brute force cannot go through input
     * */
    private function iterateThroughRegionalSolutions(int $index, array $traces): Generator
    {
        if ($index === count($this->regions)) {
            yield $traces;
            return;
        }

        // start with most expansive first
        $current_region = $this->regions[count($this->regions) - 1 - $index];
        $solution_range = range(0, $current_region->getSolutionsCount() - 1);
        $solution_gen = $current_region->getSolution();
        foreach($solution_range as $r) {
            $traces[$index] = $solution_gen->current();
            $solution_gen->next();
            yield from $this->iterateThroughRegionalSolutions($index + 1, $traces);
            unset($traces[$index]);
        }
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

    public function setArea(Area $a): void
    {
        $this->area = $a;
    }

    private function setSingleCircuitTrace(bool $valid): void
    {
        $this->single_circuit_trace = $valid;
    }

    public function setCharStats(array $cs): void
    {
        foreach($cs as $k=>$v) $this->char_stats[$k] = $v;
    }

    public function setPotentialTilesCount(int $ptc): void
    {
        $this->potential_tiles_count = $ptc;
    }

    private function setTileByTile(): void
    {
        $tiles = $this->getDamagedTiles();
        $pre_run_version = count($tiles);
        Logger::log('tiles', sprintf("There are %d damaged tiles before", $pre_run_version), true);
        while (($tile_coords = array_shift($tiles)) !== null) {
            $possibilities = $this->getTilePossibilities($tile_coords);
            if (count($possibilities) === 1) {
                $trace = reset($possibilities);
                $this->setMap($trace->value, $tile_coords);
            }
        }
        $tiles = $this->getDamagedTiles();
        $post_run_version = count($tiles);
        Logger::log('tiles', sprintf("There are %d damaged tiles after", $post_run_version), true);
        if ($post_run_version < $pre_run_version) {
            $this->setTileByTile();
        }
    }

    public function solve(): void
    {
        if (!($this instanceof MainboardChild)) {
            $this->findDamagedTileRegions();

            $this->solveDamagedTileRegions();

            $snapshot = [];
            foreach(range(0, $this->rows-1) as $r) $snapshot[] = sprintf("%s", $this->getRowAsString($r));
            $validator = new MainboardChild($snapshot);
            $validator->setCharStats($this->getStats());
            $validator->setPotentialTilesCount($this->getPotentialTilesCount());

            $found = false;
            $gen = $this->solveWithRegionSolutions();
            $attempt = 1;
            while(!$found && ($gen->valid())) {
                $possible_traces = $gen->current();
                $gen->next();

                // apply regional solution by incremental trace price
                while(($region_traces = array_shift($possible_traces)) !== null) {
                    foreach($region_traces as $reg_trace) {
                        //print_r($reg_trace);
                        $validator->setMap($reg_trace->trace->value, $reg_trace->point);
                    }
                }
                $found = $validator->validateOneCircuitPath();

                if ($found) {
                    // stop all region generators and copy solution to main
                    foreach($this->regions as $region) {
                        $region->stopGeneratingSolutions();
                    }

                    $range_y = range(0, $this->rows - 1);
                    $range_x = range(0, $this->cols - 1);
                    foreach($range_y as $y) {
                        foreach($range_x as $x) {
                            $p = new Point($x, $y);
                            $this->setMap($validator->getMap($p), $p);
                        }
                    }

                    $this->setSingleCircuitTrace(true);
                }
            }
        }
    }

    private function solveDamagedTileRegions(): void
    {
        // sort regions by solutions price
        $maxlength = 0;
        foreach($this->regions as $region) {
            $nb_found = 0;
            foreach($region->findPath([$region, 'checkNoLocalLoops']) as $possible_paths) $nb_found++;
            $pw = $region->sortSolutionsByPrice();
            $maxlength = max($maxlength, strlen($pw));
        }
        $padding = str_repeat("0", $maxlength);
        usort($this->regions, function($a, $b) use ($maxlength, $padding) {
            $a_ = substr("$padding{$a->getSolutionsPriceWeight()}", -1 * $maxlength);
            $b_ = substr("$padding{$b->getSolutionsPriceWeight()}", -1 * $maxlength);
            return strcmp($a_, $b_);
        });

        // itarate through solutions...
        foreach($this->regions as $region) {
            Logger::log('regions', (string) $region, true);
        }
    }

    private function solveWithRegionSolutions(): Generator
    {
        $rows = $this->rows;
        $cols = $this->cols;
        $parent = range(0, $rows * $cols - 1);
        $find = function(int $x) use (&$parent): int {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }
            return $x;
        };

        // Contract fixed tiles into connected components
        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $ch = (string) $this->map[$y][$x];
                if ($ch === '#' || $ch === '.') continue;
                $id = $y * $cols + $x;
                $m = Trace::maskFromChar($ch);
                if (($m & 2) !== 0 && $x + 1 < $cols) {
                    $nch = (string) $this->map[$y][$x + 1];
                    if ($nch !== '.' && $nch !== '#' && (Trace::maskFromChar($nch) & 8) !== 0) {
                        $ra = $find($id);
                        $rb = $find($id + 1);
                        if ($ra !== $rb) $parent[$rb] = $ra;
                    }
                }
                if (($m & 4) !== 0 && $y + 1 < $rows) {
                    $nch = (string) $this->map[$y + 1][$x];
                    if ($nch !== '.' && $nch !== '#' && (Trace::maskFromChar($nch) & 1) !== 0) {
                        $ra = $find($id);
                        $rb = $find($id + $cols);
                        if ($ra !== $rb) $parent[$rb] = $ra;
                    }
                }
            }
        }

        $fixed_roots = [];
        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $ch = (string) $this->map[$y][$x];
                if ($ch !== '#' && $ch !== '.') {
                    $fixed_roots[$find($y * $cols + $x)] = true;
                }
            }
        }

        // Compress each region's solutions (already sorted by ascending price) by boundary port-pairing
        $dirs = [[0, -1, 1, 4], [1, 0, 2, 8], [0, 1, 4, 1], [-1, 0, 8, 2]];
        $region_options = [];
        foreach ($this->regions as $r_idx => $region) {
            $pts = $region->getPoints();
            $pt_set = [];
            foreach ($pts as $p) {
                $pt_set[$p->y * $cols + $p->x] = true;
            }

            $ports = [];
            foreach ($pts as $p) {
                $pid = $p->y * $cols + $p->x;
                foreach ($dirs as [$dx, $dy, $my_bit, $opp_bit]) {
                    $nx = $p->x + $dx;
                    $ny = $p->y + $dy;
                    if ($nx < 0 || $nx >= $cols || $ny < 0 || $ny >= $rows) continue;
                    $nid = $ny * $cols + $nx;
                    if (isset($pt_set[$nid])) continue;
                    $nch = (string) $this->map[$ny][$nx];
                    if ($nch !== '#' && $nch !== '.' && (Trace::maskFromChar($nch) & $opp_bit) !== 0) {
                        $ports[] = [$pid, $nid, $my_bit];
                    }
                }
            }

            $by_sig = [];
            foreach ($region->getSolutions() as $sol) {
                $loc = [];
                foreach ($pts as $p) {
                    $loc[$p->y * $cols + $p->x] = $p->y * $cols + $p->x;
                }
                $lfind = function(int $x) use (&$loc): int {
                    while ($loc[$x] !== $x) {
                        $loc[$x] = $loc[$loc[$x]];
                        $x = $loc[$x];
                    }
                    return $x;
                };
                $internal_cycle = false;
                foreach ($sol->traces as $st) {
                    $p = $st->point;
                    $pid = $p->y * $cols + $p->x;
                    $m = Trace::maskFromChar($st->trace->value);
                    if (($m & 2) !== 0 && isset($pt_set[$pid + 1])) {
                        $a = $lfind($pid);
                        $b = $lfind($pid + 1);
                        if ($a === $b) { $internal_cycle = true; break; }
                        $loc[$b] = $a;
                    }
                    if (($m & 4) !== 0 && isset($pt_set[$pid + $cols])) {
                        $a = $lfind($pid);
                        $b = $lfind($pid + $cols);
                        if ($a === $b) { $internal_cycle = true; break; }
                        $loc[$b] = $a;
                    }
                }
                if ($internal_cycle) continue;

                $groups = [];
                foreach ($ports as [$pid, $nid, $my_bit]) {
                    $px = $pid % $cols;
                    $py = intdiv($pid, $cols);
                    $k = "($px,$py)";
                    if ((Trace::maskFromChar($sol->traces[$k]->trace->value) & $my_bit) !== 0) {
                        $groups[$lfind($pid)][] = $nid;
                    }
                }

                $pairs = [];
                $valid_ports = true;
                foreach ($groups as $g) {
                    if (count($g) !== 2) { $valid_ports = false; break; }
                    $ra = $find($g[0]);
                    $rb = $find($g[1]);
                    $pairs[] = $ra <= $rb ? [$ra, $rb] : [$rb, $ra];
                }
                if (!$valid_ports) continue;

                usort($pairs, fn($x, $y) => $x[0] <=> $y[0] ?: $x[1] <=> $y[1]);
                $sig = json_encode($pairs);
                if (!isset($by_sig[$sig])) {
                    $by_sig[$sig] = ['pairs' => $pairs, 'traces' => $sol->traces];
                }
            }
            $region_options[$r_idx] = array_values($by_sig);
        }

        $uf = [];
        foreach (array_keys($fixed_roots) as $cid) {
            $uf[$cid] = $cid;
        }

        $can_apply = function(array $uf, array $pairs, int $remaining_regions, int $comp_count): ?array {
            $uf_find = function(int $x) use (&$uf): int {
                while ($uf[$x] !== $x) {
                    $uf[$x] = $uf[$uf[$x]];
                    $x = $uf[$x];
                }
                return $x;
            };
            $p_count = count($pairs);
            foreach ($pairs as $pi => [$a, $b]) {
                $ra = $uf_find($a);
                $rb = $uf_find($b);
                if ($ra === $rb) {
                    if ($remaining_regions > 0 || $pi < $p_count - 1 || $comp_count > 1) {
                        return null;
                    }
                } else {
                    $uf[$rb] = $ra;
                    $comp_count--;
                }
            }
            return [$uf, $comp_count];
        };

        $chosen = [];
        $search = function(array $uf, int $comp_count, array $remaining) use (&$search, &$chosen, $region_options, $can_apply): Generator {
            while (!empty($remaining)) {
                $progressed = false;
                $next_rem = [];
                $best_idx = null;
                $best_valid = null;
                $best_cnt = PHP_INT_MAX;
                $rem_count = count($remaining);
                foreach ($remaining as $r_idx) {
                    $valid = [];
                    foreach ($region_options[$r_idx] as $opt) {
                        $res = $can_apply($uf, $opt['pairs'], $rem_count - 1, $comp_count);
                        if ($res !== null) {
                            $valid[] = [$opt, $res];
                        }
                    }
                    $cnt = count($valid);
                    if ($cnt === 0) return;
                    if ($cnt === 1) {
                        [$opt, [$uf, $comp_count]] = $valid[0];
                        $chosen[$r_idx] = $opt['traces'];
                        $rem_count--;
                        $progressed = true;
                        continue;
                    }
                    $next_rem[] = $r_idx;
                    if ($cnt < $best_cnt) {
                        $best_cnt = $cnt;
                        $best_idx = $r_idx;
                        $best_valid = $valid;
                    }
                }
                $remaining = $next_rem;
                if (!$progressed) {
                    if (empty($remaining)) break;
                    $rem_without = array_values(array_filter($remaining, fn($id) => $id !== $best_idx));
                    foreach ($best_valid as [$opt, [$new_uf, $new_comp_count]]) {
                        $chosen[$best_idx] = $opt['traces'];
                        yield from $search($new_uf, $new_comp_count, $rem_without);
                        unset($chosen[$best_idx]);
                    }
                    return;
                }
            }
            if ($comp_count === 1) {
                yield array_values($chosen);
            }
        };

        yield from $search($uf, count($fixed_roots), array_keys($region_options));
    }

    private function stats(): void
    {
        $range = range(0, $this->rows - 1);
        $chars = [];
        foreach($range as $r) {
            $row = $this->getRowAsString($r)
                |> (fn($str) => str_split($str));
            array_splice($chars, count($chars), 0, $row);
        }

        $this->char_stats = array_count_values($chars);
    }

    public function validateOneCircuitPath(): bool
    {
        if ($this->getSingleCircuitTrace() === true) return true;

        $moves = $this->getSingleCiruitPathMoves(ExplorationMode::VALIDATION);
        return !$this->hasDamagedTiles() && count($moves) === $this->getPotentialTilesCount();
    }
}

class Region
{
    private Vector $ref_vector;
    private ?Point $entry_point = null;
    private ?Direction $entry_direction = null;
    private array $points_translated = [];
    private array $point_keys = [];
    private array $points_translated_set = [];
    private array $visited_checks;
    private array $solutions = [];
    private string $solutions_price_weight = "0";
    private bool $generate_solutions = true;
    private int $solution_index = 0;
    private MainboardChild $smallboard;

    public function __construct(
        private Point $origin,
        private Area $area,
        private array $points,
        private array $possibilities,
        private array $access_points,
        private array $initial_input
    ) {
        $this->ref_vector = new Vector(
            -1 * $this->origin->getX(),
            -1 * $this->origin->getY()
        );
        $this->visited_checks = array_map(fn($p) => $p->addVector($this->ref_vector)->toKey(), $this->points);
        $this->points_translated = array_map(fn($p) => $p->addVector($this->ref_vector), $this->points);
        foreach ($this->points as $i => $pt) {
            $this->point_keys[$i] = $pt->toKey();
        }
        foreach ($this->points_translated as $pt) {
            $this->points_translated_set[$pt->toKey()] = true;
        }

        $this->smallboard = new MainboardChild($this->initial_input);
        $this->smallboard->setArea($this->area->addVector($this->ref_vector));
    }

    public function __toString(): string
    {
        $points_out = [];
        foreach($this->points as $p) $points_out[] = $p->toKey();
        return sprintf(
            "Region(name: %s, origin: %s, points: %d, solutions: %d, price_weight: %d)",
            $this->getName(),
            $this->origin->toKey(),
            count($this->points),
            count($this->solutions),
            $this->getSolutionsPriceWeight(),
        );
    }

    public function checkNoLocalLoops(array $traces): bool
    {
        $history = [...$this->initial_input];
        // translate to origin reference
        foreach($traces as $step) {
            $translated_p = $step->point->addVector($this->ref_vector);
            $history[$translated_p->getY()][$translated_p->getX()] = $step->trace->value;
        }
        $smallboard = new MainboardChild($history);

        foreach($this->access_points as $dir => $dir_aps) {
            foreach($dir_aps as $ap) {
                $checks[$ap->toKey()] = ValidationResult::UNVERIFIED;
            }
        }

        $skip = false;
        $visited_all = false;
        foreach($checks as $key => $bool) {
            $ap = Point::from($key);
            $translated_p = $ap->addVector($this->ref_vector);
            $start_trace_directions = Trace::from($smallboard->getMap($translated_p))->connectsTo();
            if ($skip) continue;
            $access_p_moves = [];
            foreach($start_trace_directions as $dir) {
                if ($skip) continue;
                $te = new TraceExplorer(
                    parent: $smallboard,
                    position: $translated_p,
                    direction: $dir,
                    exploration_mode: ExplorationMode::VALIDATION,
                );
                $moves = $te->move();
                $true_arr = array_fill(0, count($moves), true);
                $access_p_moves = array_combine(array_keys($moves), $true_arr);
                $diff = array_diff($this->visited_checks, array_keys($access_p_moves));
                $doubles = array_filter($moves, fn($m) => $m>1);
                $visited_all = count($diff) === 0;
                $no_loops =  count($doubles) === 0;
                $checks[$key] = $visited_all
                    ? ValidationResult::VISITED_ALL
                    : ($no_loops ? ValidationResult::NO_LOOPS : ValidationResult::HAS_LOOPS);
                $skip = $visited_all || count($doubles) > 0;
            }
        }

        if (array_any($checks, fn($reason) => $reason === ValidationResult::VISITED_ALL)) return true;

        return !array_any($checks, fn($reason) => $reason === ValidationResult::HAS_LOOPS || $reason === ValidationResult::UNVERIFIED);
    }

    public function findPath(?callable $path_validator = null): Generator
    {
        // lets generate routes to exit as soon as possible
        // 3 possibilities for 16 tiles => over 43M routes :(
        // per region
        yield from $this->explorePossibilities(0, [], $path_validator);
    }

    public function explorePossibilities(
        int $index,
        array $traces,
        ?callable $path_validator = null,
    ): Generator
    {
        if ($index === count($this->points)) {
            $valid_routes = $path_validator !== null
                ? call_user_func($path_validator, $traces)
                : true;
            if ($valid_routes) {
                $sorted_traces = $traces;
                ksort($sorted_traces);
                $this->solutions[md5(serialize($sorted_traces))] = (object) ['traces' => $traces, 'price' => null];
                yield $traces;
            }

            // bad route -> thank you, next
            return;
        }

        // MRV: pick the unassigned point with the fewest remaining valid possibilities
        $best_idx = -1;
        $best_possibilities = [];
        $best_count = PHP_INT_MAX;
        foreach ($this->points as $i => $pt) {
            $key = $this->point_keys[$i];
            if (isset($traces[$key])) {
                continue;
            }

            $possibilities = $this->smallboard->getTilePossibilities($this->points_translated[$i]);
            $count = count($possibilities);
            if ($count === 0) {
                return;
            }
            if ($count < $best_count) {
                $best_count = $count;
                $best_idx = $i;
                $best_possibilities = $possibilities;
                if ($count === 1) {
                    break;
                }
            }
        }

        $current_point = $this->points[$best_idx];
        $translated_p = $this->points_translated[$best_idx];
        $current_key = $this->point_keys[$best_idx];
        foreach ($best_possibilities as $next_trace) {
            $traces[$current_key] = (object) [
                'point' => $current_point,
                'trace' => $next_trace
            ];
            $this->smallboard->setMap($next_trace->value, $translated_p);
            // check next
            yield from $this->explorePossibilities($index + 1, $traces, $path_validator);
            // backtrack: try next possibility for the same point
            unset($traces[$current_key]);
            $this->smallboard->setMap(Trace::DAMAGED->value, $translated_p);
        }
    }

    public function getInitialInput(): array
    {
        return $this->initial_input;
    }

    public function getName(): string
    {
        return $this->area->toKey("Area");
    }

    public function getArea(): Area
    {
        return $this->area;
    }

    public function getPoints(): array
    {
        return $this->points;
    }

    public function getPointsTranslated(): array
    {
        return $this->points_translated;
    }

    public function getSolution(): Generator
    {
        $total_solutions = count($this->solutions);
        $indexes = array_keys($this->solutions);

        while($this->generate_solutions) {
            yield $this->solutions[$indexes[$this->solution_index]]->traces;

            $this->solution_index++;
            if ($this->solution_index === $total_solutions) $this->solution_index = 0;
        }

        return;
    }

    public function getSolutionsCount(): int
    {
        return count($this->solutions);
    }

    public function getSolutions(): array
    {
        return $this->solutions;
    }

    public function getSolutionsPriceWeight(): string
    {
        return $this->solutions_price_weight;
    }

    public function hasAccessPoint(Point $p): bool
    {
        return array_any($this->access_points, function($perimeter_ap) use ($p) {
            return array_find($perimeter_ap, fn($ap) => $ap->toKey() === $p->toKey());
        });
    }

    public function isSolvable(Point $p, Trace $next_trace, array $traces): bool
    {
        $translated_p = $p->addVector($this->ref_vector);
        if (!$this->smallboard->canConnectOrthogonally($translated_p, $next_trace)) return false;

        $neighbors = $this->smallboard->getMapNeighborsFromCache($translated_p);
        $this->smallboard->setMap($next_trace->value, $translated_p);
        $solvable = true;
        foreach ($neighbors as $neighbor) {
            if (
                isset($this->points_translated_set[$neighbor->toKey()])
                && $this->smallboard->getMap($neighbor) === Trace::DAMAGED->value
                && empty($this->smallboard->getTilePossibilities($neighbor))
            ) {
                $solvable = false;
                break;
            }
        }
        $this->smallboard->setMap(Trace::DAMAGED->value, $translated_p);

        return $solvable;
    }

    public function setEntryDirection(Direction $dir): void
    {
        $this->entry_direction = $dir;
    }

    public function setEntyPoint(Point $ep): void
    {
        $this->entry_point = $ep;
    }

    public function sortSolutionsByPrice(): string
    {
        foreach($this->solutions as $md5 => $solution) {
            $history = [...$this->initial_input];
            foreach($solution->traces as $sol_trace) {
                $p = $sol_trace->point->addVector($this->ref_vector);
                $history[$p->y][$p->x] = $sol_trace->trace->value;
            }
            $smallboard = new MainboardChild($history);
            $this->solutions[$md5]->price = $smallboard->getPrintablePrice();
        }

        uasort($this->solutions, fn($a, $b) => $a->price <=> $b->price);

        $max_trace_price = max(Trace::prices());
        $factor = 1 + $this->area->getHeight() + 1000 * $this->area->getWidth();
        $max_area_price = (string) ($factor * $max_trace_price);
        $i = 0;
        foreach($this->solutions as $md5 => $solution) {
            $weight_factor = $i > 0 ? bcpow($max_area_price, (string) $i) : "0";
            $step_price = bcadd($weight_factor, (string) $solution->price);
            $this->solutions_price_weight = bcadd($this->solutions_price_weight, $step_price);
        }

        return $this->solutions_price_weight;
    }

    public function stopGeneratingSolutions(): void
    {
        $this->generate_solutions = false;
    }
}

class MainboardChild extends Mainboard {}

class TraceExplorer // implements BroadcastableInterface
{
    private array $crossroads = [];
    private array $visited = [];

    public function __construct(
        private Mainboard $parent,
        private Point $position,
        private Direction $direction,
        private ExplorationMode $exploration_mode,
    ) {}

    private function getDirection(): Direction
    {
        return $this->direction;
    }

    private function getParent(): Mainboard
    {
        return $this->parent;
    }

    private function getPosition(): Point
    {
        return $this->position;
    }

    public function move(): array
    {
        $this->visited[$this->getPosition()->toKey()] = 1;

        if ($this->getParent()->canConnect($this->getPosition(), $this->getDirection())) {
            $next_p = $this->getPosition()->addVector(Direction::getNormalisedVectorFrom($this->getDirection()));
            $next_tile = $this->getParent()->getMap($next_p);
            if ($next_tile === null) return $this->visited;

            $next_trace = Trace::from((string) $next_tile);
            // check for loops
            if (isset($this->visited[$next_p->toKey()])) {
                $this->visited[$next_p->toKey()]++;
            }

            // stops at damaged trace or visited
            if (!isset($this->visited[$next_p->toKey()]) && in_array($next_trace, Trace::assignables())) {
                $this->setPosition($next_p);
                $this->setDirectionFromTrace($next_trace);
                $this->move();
            }
        }

        return $this->visited;
    }

    private function setDirectionFromTrace(Trace $trace): void {
        match($trace) {
            Trace::HORIZONTAL, Trace::VERTICAL => $do_nothing = true, //  no changes
            Trace::CORNER_TOP_LEFT => $this->setDirectionFromCornerTopLeft(),
            Trace::CORNER_TOP_RIGHT => $this->setDirectionFromCornerTopRight(),
            Trace::CORNER_BOTTOM_RIGHT => $this->setDirectionFromCornerBottomRight(),
            Trace::CORNER_BOTTOM_LEFT => $this->setDirectionFromCornerBottomLeft(),
            default => throw new LogicException("Trace {$trace->value} is not an assignable path to explore")
        };
    }

    private function setDirectionFromCornerTopLeft(): void
    {
        $this->direction = match($this->direction) {
            Direction::WEST => Direction::SOUTH,
            Direction::NORTH => Direction::EAST,
            default => throw new LogicException("Trace F cannot accept incoming {$this->direction->name}")
        };
    }

    private function setDirectionFromCornerTopRight(): void
    {
        $this->direction = match($this->direction) {
            Direction::EAST => Direction::SOUTH,
            Direction::NORTH => Direction::WEST,
            default => throw new LogicException("Trace 7 cannot accept incoming {$this->direction->name}")
        };
    }

    private function setDirectionFromCornerBottomRight(): void
    {
        $this->direction = match($this->direction) {
            Direction::EAST => Direction::NORTH,
            Direction::SOUTH => Direction::WEST,
            default => throw new LogicException("Trace J cannot accept incoming {$this->direction->name}")
        };
    }

    private function setDirectionFromCornerBottomLeft(): void
    {
        $this->direction = match($this->direction) {
            Direction::WEST => Direction::NORTH,
            Direction::SOUTH => Direction::EAST,
            default => throw new LogicException("Trace L cannot accept incoming {$this->direction->name}")
        };
    }

    private function setPosition(Point $p): void
    {
        $this->position = $p;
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

    public function connectsTo(): array
    {
        return match($this) {
            self::HORIZONTAL => [Direction::WEST, Direction::EAST],
            self::VERTICAL => [Direction::SOUTH, Direction::NORTH],
            self::CORNER_TOP_LEFT => [Direction::EAST, Direction::SOUTH],
            self::CORNER_TOP_RIGHT => [Direction::WEST, Direction::SOUTH],
            self::CORNER_BOTTOM_RIGHT => [Direction::NORTH, Direction::WEST],
            self::CORNER_BOTTOM_LEFT => [Direction::NORTH, Direction::EAST],
            default => []
        };
    }

    /** @return array<int, Trace> */
    public static function assignables(): array
    {
        static $assignables = [
            self::VERTICAL,
            self::HORIZONTAL,
            self::CORNER_TOP_LEFT,
            self::CORNER_TOP_RIGHT,
            self::CORNER_BOTTOM_LEFT,
            self::CORNER_BOTTOM_RIGHT,
        ];

        return $assignables;
    }

    public static function maskFromChar(string|int $ch): int
    {
        return match((string) $ch) {
            '|' => 5,   // N | S
            '-' => 10,  // E | W
            'F' => 6,   // E | S
            '7' => 12,  // S | W
            'J' => 9,   // N | W
            'L' => 3,   // N | E
            default => 0,
        };
    }

    public static function prices(): array
    {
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

enum ExplorationMode {
    case EXPLORATION;
    case VALIDATION;
}

enum ValidationResult {
    case VISITED_ALL;
    case NO_LOOPS;
    case HAS_LOOPS;
    case UNVERIFIED;
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
