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
        $r = new Robot(($this->parser->getInput())[0]);
        echo sprintf("Part 1: %d\n", $r->distance);
        echo sprintf("Part 2: %d\n", $r->longuest_distance);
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

class Robot
{
    /** @var array<string, Waypoint> */
    public static array $waypoints = [
        'r' => Waypoint::red,
        'o' => Waypoint::orange,
        'y' => Waypoint::yellow,
        'g' => Waypoint::green,
        'b' => Waypoint::blue,
        'v' => Waypoint::violet
    ];

    public int $distance;
    public int $longuest_distance;
    public string $longuest_program;
    public array $fdm;

    public function __construct(public string $program)
    {
        $this->distance = $this->calculateDistance();
        $this->fdm = $this->getFurthestDistanceMap();
        $this->longuestDistance();
    }

    public function calculateDistance(): int
    {
        $distance = 0;
        $track = $this->getTrack();
        $length = strlen($track) / 2;
        $instructions = str_split($this->program);
        $current_index = 0;
        foreach ($instructions as $current_instruction) {
            $offset = strpos($track, $current_instruction, $current_index + 1);
            if ($offset === false) {
                throw new Exception("Invalid instruction: $current_instruction");
            }
            $distance+= ($offset - $current_index);
            if ($offset >= $length) {
                $offset-= $length;
            }

            $current_index = $offset;
        }

        return $distance;
    }

    private function getTrack(): string
    {
        return str_repeat(implode('', array_keys(self::$waypoints)), 2);
    }

    private function getWaypointsFrequencies(): array
    {
        return array_count_values(str_split($this->program));
    }

    private function getFurthestDistanceMap(): array
    {
        $furthest_distance_map = [];
        $track = $this->getTrack();
        $length = strlen($track) / 2;
        $waypoints = array_keys(self::$waypoints);
        foreach ($waypoints as $waypoint) {
            $offset = strrpos($track, $waypoint);
            $distances = [];
            for($i = $length; $i > 0; $i--) {
                $distances[$track[$offset]] = $i;
                $offset--;
            }
            $furthest_distance_map[$waypoint] = (object) $distances;
        }

        return $furthest_distance_map;
    }

    /**
     * get next waypoint and distance to it
     * @param string $wp
     * @param array<string, int> $frequencies
     * @return WaypointDistance
     */
    private function getNextWaypoint(string $wp, array $frequencies): ?WaypointDistance
    {
        /** @var ?int */
        $f = array_find($frequencies, fn($fq) => $fq > 0);
        if ($f === null) return null;

        $furthest = $this->fdm[$wp];
        foreach ($furthest as $next_wp => $distance) {
            if (isset($frequencies[$next_wp]) && $frequencies[$next_wp] > 0) {
                return new WaypointDistance(Waypoint::from($next_wp), $distance);
            }
        }

        return null;
    }

    public function longuestDistance(): int
    {
        $this->longuest_distance = 0;
        $this->longuest_program = '';
        $current_waypoint = 'r';
        $frequencies = $this->getWaypointsFrequencies();
        $n = strlen($this->program);
        while($n > 0) {
            $next = $this->getNextWaypoint($current_waypoint, $frequencies);
            if ($next === null) {
                throw new \Exception("Missing next waypoint for $current_waypoint");
            }

            $current_waypoint = $next->waypoint->value;
            $this->longuest_program.= $current_waypoint;
            $this->longuest_distance+= $next->distance;
            $frequencies[$current_waypoint]--;
            $n--;
        }

        return $this->longuest_distance;
    }
}

enum Waypoint: string
{
    case red = 'r';
    case orange = 'o';
    case yellow = 'y';
    case green = 'g';
    case blue = 'b';
    case violet = 'v';
}

class WaypointDistance
{
    public function __construct(public Waypoint $waypoint, public int $distance) {}
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
