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
        Logger::$should_log = $this->debug_mode || self::isTestMode();

        $path = pathinfo($path, PATHINFO_FILENAME);
        $this->parser = new Parser($path);
        Logger::$logger = (string) ($path . '.log');
        if (Logger::$should_log) $this->initLogs(['calc']);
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
        $als = new AirfieldLightSystem($this->parser->getInput());
        echo sprintf("Part 1: %d\n", $als->getCenterLightId());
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

class AirfieldLightSystem
{

    public const string CONNECTION_DELIMITER = '-';
    public const string LIGHT_DELIMITER = ',';

    public readonly int $nb_lights;
    public readonly int $rows;
    public readonly int $cols;
    public readonly int $center_light_id;

    public array $connections;
    public array $lights;
    public array $corners;
    public array $walls;
    public array $lights_found;
    public array $explore_next;

    public function __construct(array $args)
    {
        $this->connections = [];
        $this->lights = [];
        $this->corners = [];
        $this->walls = [];
        $this->lights_found = [];
        $this->explore_next = [];

        $this->parse($args);
        $this->validate();
        $this->exploreInnerLights();
        $this->setCenterLight();
    }

    private function addConnection(string $conn_id, string $light_a, string $light_b): void
    {
        if (!isset($this->connections[$conn_id])) {
            $this->connections[$conn_id] = new Connection($conn_id, $light_a, $light_b);
            $this->addLight($light_a);
            $this->addLight($light_b);
        }

        $this->getLight($light_a)?->connectedTo($light_b);
        $this->getLight($light_b)?->connectedTo($light_a);
    }

    private function addLight(string $light_id): void
    {
        if (!isset($this->lights[$light_id])) {
            $this->lights[$light_id] = new Light($light_id);
        }
    }

    private function findCorners(): void
    {
        $this->corners = array_filter(
            $this->lights,
            fn(Light $l): bool => $l->getNbConnections() === 2,
        );

        if (count($this->corners) !== 4) {
            throw new LogicException(sprintf("There must be 4 cornes to a grid, Found %d", count($this->corners)));
        }

        foreach($this->corners as $c) {
            $this->foundLight($c->getName());
        }
    }

    private function foundLight(string $light_id): void
    {
        $light = $this->getLight($light_id);
        if ($light && isset($this->lights_found[$light_id])) {
            $this->lights_found[$light_id] = true;
            $this->setExploreNext([$light_id, ...$light->getConnections()]);
        }
    }

    private function findPerimeterLights(): void
    {
        // start with corners
        $perimeter_light_ids = $this->getExploreNext();
        if (empty($perimeter_light_ids)) {
            throw new LogicException("Corners should be connected to perimiter grid lights!");
        }

        $to_find_start = $this->getNbLightsLeftToFind();
        foreach($perimeter_light_ids as $perimeter_light_id) {
            $this->foundLight((string) $perimeter_light_id);
        }
        $to_find_after = $this->getNbLightsLeftToFind();
        if ($to_find_after >= $to_find_start) {
            throw new LogicException("Perimeter lights connected to corners were not found!");
        }
    }

    private function exploreInnerLights(): void
    {
        // explore grid in concentric smaller layers until center
        while($this->getNbLightsLeftToFind() > 1) {
            $inner_light_ids = $this->getExploreNext();
            if (empty($inner_light_ids)) {
                throw new LogicException("Could not find connected inner lights to explore!");
            }

            foreach($inner_light_ids as $inner_light_id) {
                $this->foundLight((string) $inner_light_id);
            }
        }
    }

    public function getCenterLightId(): int
    {
        return $this->center_light_id;
    }

    private function getConnectionName(string $light_1, string $light_2): string
    {
        $light_a = min($light_1, $light_2);
        $light_b = max($light_1, $light_2);

        return sprintf("%s%s%s", $light_a, self::CONNECTION_DELIMITER, $light_b);
    }

    public function getExploreNext(): array
    {
        $result = [];
        foreach($this->explore_next as $k => $v) {
            if ($v) {
                $result[] = $k;
                $this->explore_next[$k] = false;
            }
        }

        return $result;
    }

    public function getLight(string $light_id): ?Light
    {
        return $this->lights[$light_id] ?? null;
    }

    public function getNbLightsLeftToFind(): int
    {
        $how_many = array_reduce(
            $this->lights_found,
            fn($carry, $found) => $carry + ($found ? 1 : 0),
            0
        );

        return $this->nb_lights - $how_many;
    }

    /** @param array<int, string> $lines */
    private function parse(array $lines): void
    {
        foreach($lines as $line) {
            [$main_light, $connect_to_lights] = explode(self::CONNECTION_DELIMITER, $line);
            $secondary_lights = explode(self::LIGHT_DELIMITER, $connect_to_lights);
            foreach($secondary_lights as $sec_light) {
                $conn_id = $this->getConnectionName($main_light, $sec_light);
                [$light_a, $light_b] = explode(self::CONNECTION_DELIMITER, $conn_id);
                $this->addConnection($conn_id, $light_a, $light_b);
            }
        }
    }

    private function setExploreNext(string|array $light_id): void
    {
        $ids = is_array($light_id) ? $light_id : [$light_id];

        foreach ($ids as $id) {
            if ($this->lights_found[$id] === false && !isset($this->explore_next[$id])) {
                $this->explore_next[$id] = true;
            }

            if ($this->lights_found[$id] === true && isset($this->explore_next[$id])) {
                unset($this->explore_next[$id]);
            }
        }
    }

    private function setDim(): void
    {
        $this->nb_lights = count($this->lights);

        $dim = (int) sqrt($this->nb_lights);
        if (pow($dim, 2) !== $this->nb_lights) {
            throw new LogicException(sprintf(
                "The grid must const of a square. SQRT(%d) = %d is not an interger",
                $this->nb_lights,
                $dim
            ));
        }

        $this->rows = (int) $dim;
        $this->cols = (int) $dim;

        $light_ids = array_keys($this->lights);
        $not_found = array_fill(0, count($this->lights), false);
        $this->lights_found = array_combine($light_ids, $not_found);
    }

    private function setCenterLight(): void
    {
        if (($to_find = $this->getNbLightsLeftToFind()) !== 1) {
            throw new LogicException(sprintf("There should only be 1 light at the center, found %d to explore!", $to_find));
        }

        $explore = $this->getExploreNext();
        $this->center_light_id = $explore[0];
        $this->foundLight((string) $this->center_light_id);
    }

    private function validate(): void
    {
        $this->setDim();
        $this->findCorners();
        $this->findPerimeterLights();
    }
}

class Connection
{
    public function __construct(
        public readonly string $name,
        public readonly string $light_a,
        public readonly string $light_b,
    ) {}
}

class Light
{
    public array $connections;

    public function __construct(public readonly string $name)
    {
        $this->connections = [];
    }

    public function __toString(): string
    {
        return sprintf(
            "Light(name: %s, connections: %s)",
            $this->getName(),
            implode(", ", $this->connections)
        );
    }

    public function connectedTo(string $name): void
    {
        if (!in_array(haystack: $this->connections, needle: $name)) {
            $this->connections[] = $name;
        }
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getConnections(): array
    {
        return $this->connections;
    }

    public function getNbConnections(): int
    {
        return count($this->connections);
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
