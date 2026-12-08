<?php

declare(strict_types=1);

error_reporting(E_ALL);
require_once __DIR__ . '/../utils.php';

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
        $als = new AirfieldLightSystem($this->parser->getInput(), $this->loadEnv());
        echo sprintf("Part 1: %d\n", $als->getCenterLightId());
        echo sprintf("Part 2: %s\n", trim($als->getLightCoords($als->getCoordsOutput(), Reference::GRID)->toKey(), '()'));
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

class AirfieldLightSystem
{
    public const string CONNECTION_DELIMITER = '-';
    public const string LIGHT_DELIMITER = ',';
    public const string COORDS_DELIMITER = ',';
    public const string COORDS_LIGHT_1 = 'COORDS_ID_1';
    public const string COORDS_LIGHT_2 = 'COORDS_ID_2';
    public const string COORDS_LIGHT_3 = 'COORDS_ID_3';
    public const string COORDS_OUTPUT = 'COORDS_OUTPUT';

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
    public array $coords;
    public array $ref_coords;
    /** @var array<string, Vector> */
    public array $vectors;

    public function __construct(array $args, public readonly array $env)
    {
        $this->connections = [];
        $this->lights = [];
        $this->corners = [];
        $this->walls = [];
        $this->lights_found = [];
        $this->explore_next = [];
        $this->coords = [];
        $this->ref_coords = [];
        $this->vectors = [];

        $this->parse($args);
        $this->validate();
        $this->exploreInnerLights();
        $this->setCenterLight();
        $this->setCoordVectors();
        // recursive from center to perimeter layer
        $this->setCoordsFromCenterLight((string) $this->getCenterLightId(), new Point(0, 0));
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

    private function checkCoordsComplete(): void
    {
        $coords_completed = array_filter(
            $this->coords,
            fn($e) => $e instanceof Point
        );

        if (count($coords_completed) === $this->nb_lights) {
            $this->setCoordsFromGrid();
        }
    }

    private function findCorners(): void
    {
        $this->corners = array_filter(
            $this->lights,
            fn(Light $l): bool => $l->getNbConnections() === 2,
        );

        if (count($this->corners) !== 4) {
            var_dump($this->corners);
            throw new LogicException(sprintf("There must be 4 cornes to a grid, Found %d", count($this->corners)));
        }

        foreach($this->corners as $c) {
            $this->foundLight($c->getName());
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

    private function foundLight(string $light_id): void
    {
        $light = $this->getLight($light_id);
        if ($light && isset($this->lights_found[$light_id])) {
            $this->lights_found[$light_id] = true;
            $this->setExploreNext([$light_id, ...$light->getConnections()]);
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

    public function getCoordsOutput(): string
    {
        return $this->env[self::COORDS_OUTPUT];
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

    public function getLight(string $light_id, ?Tag $with_tag = null): ?Light
    {
        return $this->lights[$light_id]?->setTag($with_tag) ?? null;
    }

    public function getLightCoords(string $light_id, Reference $ref = Reference::CENTER_LIGHT): ?Point
    {
        $coords = $ref === Reference::CENTER_LIGHT ? 'coords' : 'ref_coords';
        return $this->$coords[$light_id] ?? null;
    }

    public function getLightCoordsNeighbors(string $light_id, Reference $ref = Reference::CENTER_LIGHT): array
    {
        $around_p = $this->getLightCoords($light_id, $ref);
        if ($around_p === null) throw new LogicException(sprintf("404 - LIGHT NOT FOUND %s", $light_id));

        $pos_e = $around_p->addVector(Direction::OFFSET_EAST);
        $pos_w = $around_p->addVector(Direction::OFFSET_WEST);
        $pos_n = $around_p->addVector(Direction::OFFSET_NORTH);
        $pos_s = $around_p->addVector(Direction::OFFSET_SOUTH);
        $pos_ne = $pos_n->addVector(Direction::OFFSET_EAST);
        $pos_nw = $pos_n->addVector(Direction::OFFSET_WEST);
        $pos_se = $pos_s->addVector(Direction::OFFSET_EAST);
        $pos_sw = $pos_s->addVector(Direction::OFFSET_WEST);

        return [
            'n' => $pos_n,
            'ne' => $pos_ne,
            'e' => $pos_e,
            'se' => $pos_se,
            's' => $pos_s,
            'sw' => $pos_sw,
            'w' => $pos_w,
            'nw' => $pos_nw,
        ];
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

    public function getVector(string $name): ?Vector
    {
        return $this->vectors[$name] ?? null;
    }

    public function getVectors(): array
    {
        return $this->vectors;
    }

    private function loadCoords(): void
    {
        if (empty($this->env)) {
            throw new InvalidArgumentException("Missing env vars");
        }

        $range = range(1, 3);
        foreach($range as $r) {
            $coords_light = sprintf("COORDS_LIGHT_%d", $r);
            if (!isset($this->env[self::{$coords_light}])) {
                throw new InvalidArgumentException("Missing env var coordinates for Light $r");
            }

            $pos = explode(self::COORDS_DELIMITER, $this->env[self::{$coords_light}])
                |> (fn($arr) => array_map(intval(...), $arr));
            $this->setLightCoords((string) $r, Point::create($pos), Reference::GRID);
        }

        if (!isset($this->env[self::COORDS_OUTPUT])) {
            throw new InvalidArgumentException("Missing env var coordinates for COORDS_OUTPUT");
        }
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

    private function setCoordsFromGrid(): void
    {
        // transform coords until we match our P1, P2, P3 vectors
        $grid = [];
        foreach($this->coords as $light_id => $coords) {
            $grid[(int) $light_id] = $coords;
        }

        $light_grid = new LightGrid($grid);
        $vectors = [
            'v12' => $this->getVector('v12'),
            'v13' => $this->getVector('v13'),
            'v23' => $this->getVector('v23'),
        ];
        $transform = $light_grid->findTransform($vectors);
        $trans_grid = $light_grid->transformGrid($transform);
        $translation = Vector::from($trans_grid->getPoint(1), $this->getLightCoords("1", Reference::GRID));
        foreach($trans_grid->getPoints() as $light_id => $point) {
            $this->setLightCoords((string) $light_id, $point->addVector($translation), Reference::GRID);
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

    private function setCoordVectors(): void
    {
        $ref = Reference::GRID;
        $this->setVector("v12", Vector::from($this->getLightCoords("1", $ref), $this->getLightCoords("2", $ref)));
        $this->setVector("v13", Vector::from($this->getLightCoords("1", $ref), $this->getLightCoords("3", $ref)));
        $this->setVector("v23", Vector::from($this->getLightCoords("2", $ref), $this->getLightCoords("3", $ref)));
    }

    private function setCoordsFromCenterLight(string $light_id, Point $p): void
    {
        $light = $this->getLight($light_id) ?? null;
        if ($light === null) throw new LogicException(sprintf("404 - Light %s not found", $light_id));

        if ($this->getLightCoords($light_id) === null) {
            $this->setLightCoords($light_id, $p);
        }

        /** @var array<int, string> */
        $connections = $light->getConnections();
        $child_connections = [];
        $context = [];
        foreach ($connections as $conn) {
            $child_conns = $this->getLight($conn)?->getConnections() ?? [];
            $child_connections[$conn] = array_filter($child_conns, fn($id) => $id !== $light_id);
            $context = [...$context, ...$child_connections[$conn]];
        }

        // remove out of context points
        $out_of_context = array_filter(array_count_values($context), fn($nb) => $nb === 1);
        foreach($child_connections as $conn => $values) {
            $filtered = array_filter($values, fn($v) => !isset($out_of_context[$v]));
            $child_connections[$conn] = array_values($filtered);
        }

        // already processed?
        $processed_lights = array_map(fn($id) => $this->getLightCoords((string) $id), array_keys($child_connections));
        if ((array_all($processed_lights, fn($p) => $p instanceof Point))) return;

        $nb = $light->getNbConnections();
        $error_msg = sprintf("Invalid count of connections (%d) for light %s, requires 2-4 connections", $nb, $light_id);
        match($nb) {
            4 => $this->setInnerLightCoordsFromCenter($light, $child_connections),
            3 => $this->setPerimiterLightCoordsFromCenter($light, $child_connections),
            2 => $this->setCornerLightCoordsFromCenter($light, $child_connections),
            default => throw new LogicException($error_msg),
        };

        $this->checkCoordsComplete();
    }

    private function setCornerLightCoordsFromCenter(Light $light, array $filter_connections): void
    {
        // echo "TODO Corner $light\n";
    }

    private function setLightCoords(string $light_id, Point $p, Reference $ref = Reference::CENTER_LIGHT): void
    {
        if ($this->getLight($light_id)) {
            $coords = $ref === Reference::CENTER_LIGHT ? 'coords' : 'ref_coords';
            $this->$coords[$light_id] = $p;
        }
    }

    private function setInnerLightCoordsFromCenter(Light $light, array $filter_connections): void
    {
        $from_light_coords = $this->getLightCoords($light->getName());
        if ($from_light_coords === null) {
            throw new LogicException(sprintf("Coordinates missing for light %s", $light->getName()));
        }

        $keys = array_keys($filter_connections);
        // $corners = [];
        $corners_to = [];
        // $neighbors = [];
        $opposites = [];
        $l = count($filter_connections);
        for ($i = 0; $i < $l; $i++) {
            // $neighbors[$keys[$i]] = [];
            for ($j = 0; $j < $l; $j++) {
                if ($j === $i) continue;
                $inter = array_intersect($filter_connections[$keys[$i]], $filter_connections[$keys[$j]]);
                if (!empty($inter)) {
                    $inter_ = reset($inter);
                    if (!isset($corners_to[$inter_])) {
                        $corners_to[$inter_] = [$keys[$j], $keys[$i]];
                    }
                }

                if (empty($inter)) {
                    $opposites[$keys[$i]] = $keys[$j];
                    $opposites[$keys[$j]] = $keys[$i];
                }
            }
        }

        if (count($opposites) !== 4 || count($corners_to) !== 4) {
            throw new LogicException(sprintf("We not have 2 opposites for %s", $light->getName()));
        }

        $known_lights = [];
        $perimeter = array_unique([...$opposites, ...array_keys($corners_to)]);
        foreach($perimeter as $light_id) {
            $id = (string) $light_id;
            $tag = in_array($light_id, $opposites) ? Tag::OPPOSITE : Tag::CORNER;
            $l = $this->getLight($id, $tag);
            if ($l === null) throw new LogicException(sprintf("404 - LIGHT NOT FOUND (%s)", $id));
            $coords = $this->getLightCoords($id);
            if ($coords) $known_lights[$light_id] = new KnownLight(
                light: $l,
                position: $coords,
                vector: Vector::from($from_light_coords, $coords),
                direction: Direction::fromNormaliedVector(Vector::from($from_light_coords, $coords)),
            );
        }
        $params = new LightCoordinatesParams(
            $filter_connections,
            $corners_to,
            $opposites,
            $known_lights
        );
        $this->setOppositeLightsFrom($light, $params);

        foreach(array_keys($corners_to) as $light_id) {
            $coords = $this->getLightCoords((string) $light_id);
            if ($coords === null) throw new LogicException(sprintf("404 - LIGHT NOT FOUND %s", $light_id));

            $this->setCoordsFromCenterLight((string) $light_id, $coords);
        }
    }

    private function setOppositeLightsFrom(
        Light $light,
        LightCoordinatesParams $p,
    ): void {
        $coords = $this->getLightCoordsNeighbors($light->getName());
        if (!empty($p->known_lights)) {
            // set known opposites
            $local_values = [];
            $unknowns = [];
            foreach(Direction::cases() as $dir) { $unknowns[$dir->value] = true; }
            foreach($p->known_lights as $kl) {
                if ($kl->light->hasTag(Tag::OPPOSITE)) {
                    $opposite_dir = $kl->direction->getOpposite()->value;
                    $opposite_val = $p->opposites[(int) $kl->light->getName()];
                    $local_values[$kl->direction->value] = (int) $kl->light->getName();
                    $local_values[$opposite_dir] = $opposite_val;
                    if ($this->getLightCoords((string) $opposite_val) === null) {
                        $this->setLightCoords((string) $opposite_val, $coords[$opposite_dir]);
                    }
                    unset($unknowns[$kl->direction->value]);
                    unset($unknowns[$opposite_dir]);
                }

                if ($kl->light->hasTag(Tag::CORNER)) {
                    $local_values[$kl->direction->value] = (int) $kl->light->getName();
                    unset($unknowns[$kl->direction->value]);
                }
            }

            // unknowns should only be corners
            foreach($unknowns as $corner_dir => $unknown_val) {
                if (strlen($corner_dir) !== 2) {
                    throw new LogicException(sprintf("There should only be unknown corners left! Unknown direction: ", $corner_dir));
                }
                $ortho_dir = str_split($corner_dir);
                $values = [$local_values[$ortho_dir[0]], $local_values[$ortho_dir[1]]];
                $corner_val = $p->getCornerValue($values);
                $this->setLightCoords((string) $corner_val, $coords[$corner_dir]);
                unset($unknowns[$corner_dir]);
            }
        } else {
            // set NE corner
            $corners = array_keys($p->corners_to);
            $orthos = array_values($p->corners_to);
            $n = $orthos[0][0];
            $e = $orthos[0][1];
            $this->setLightCoords((string) $corners[0], $coords['ne']);
            $this->setLightCoords((string) $n, $coords['n']);
            $this->setLightCoords((string) $e, $coords['e']);
            // set S and W
            $s = $p->opposites[$orthos[0][0]];
            $w = $p->opposites[$orthos[0][1]];
            $this->setLightCoords((string) $s, $coords['s']);
            $this->setLightCoords((string) $w, $coords['w']);
            // set SE corner
            $this->setLightCoords((string) $p->getCornerValue([$s, $e]), $coords['se']);
            // set SW corner
            $this->setLightCoords((string) $p->getCornerValue([$s, $w]), $coords['sw']);
            // set NW corner
            $this->setLightCoords((string) $p->getCornerValue([$n, $w]), $coords['nw']);
        }
    }

    private function setPerimiterLightCoordsFromCenter(Light $light, array $filter_connections): void
    {
        // echo "TODO Perimiter $light\n";
    }

    private function setVector(string $name, Vector $v): void
    {
        $this->vectors[$name] = $v;
    }

    private function validate(): void
    {
        $this->setDim();
        $this->loadCoords();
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
    public array $tags;

    public function __construct(public readonly string $name)
    {
        $this->connections = [];
        $this->tags = [];
    }

    public function __toString(): string
    {
        return sprintf(
            "Light(name: %s, connections: %s)",
            $this->getName(),
            implode(", ", $this->connections)
        );
    }

    public function clearTags(): void
    {
        $this->tags = [];
    }

    public function connectedTo(string $name): void
    {
        if (!in_array(haystack: $this->connections, needle: $name)) {
            $this->connections[] = $name;
        }
    }

    public function hasTag(Tag $tag): bool
    {
        return isset($this->tags[$tag->name]);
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

    public function isConnectedTo(string $name): bool
    {
        return in_array(haystack: $this->connections, needle: $name);
    }

    public function setTag(?Tag $t = null): static
    {
        if ($t !== null) $this->tags[$t->name] = true;
        return $this;
    }
}

readonly class LightCoordinatesParams
{
    public function __construct(
        public array $connections,
        public array $corners_to,
        public array $opposites,
        /** @var array<int, KnownLight> */
        public array $known_lights,
    ) {}

    /**
     * Summary of getCornerCoords
     * @param array<int, string> $local_grid
     * @return Vector[]
     */
    public function getCornerCoords(array $local_grid): array
    {
        $local_keys = array_flip($local_grid);
        $corner_pos = [];
        foreach(array_keys($this->corners_to) as $c) {
            $ortho = array_filter($this->connections, fn($conn) => in_array($c, $conn));
            $ortho_keys = array_keys($ortho);
            $corner_pos[$c] = array_map(fn($id) => $local_keys[$id], $ortho_keys)
                |> (implode(...))
                |> ($this->normaliseDirection(...))
                |> (Direction::getNormalisedVectorFrom(...));
        }
        return $corner_pos;
    }

    public function getCornerValue($values): ?int
    {
        $cmp_values = [...$values];
        sort($cmp_values, SORT_NUMERIC);
        $key_cmp = implode('_', $cmp_values);
        return array_find_key($this->corners_to, function($light_ids) use ($key_cmp) {
            $cmp_light_ids = [...$light_ids];
            sort($cmp_light_ids, SORT_NUMERIC);
            $light_cmp = implode('_', $cmp_light_ids);
            return $light_cmp === $key_cmp;
        });
    }

    public function normaliseDirection(string $d): string
    {
        $transf = [
            'en' => 'ne',
            'es' => 'se',
            'wn' => 'nw',
            'ws' => 'sw'
        ];
        return $transf[$d] ?? $d;
    }
}

readonly class KnownLight
{
    public function __construct(
        public Light $light,
        public Point $position,
        public Vector $vector,
        public Direction $direction,
    ) {}
}

class LightGrid
{
    public function __construct(
        /** @var array<int, Point> */
        public array $points
    ) {}

    public function getPoint(int $light_id): ?Point
    {
        return $this->points[$light_id] ?? null;
    }

    /**
     * Summary of getPoints
     * @return array<int, Point>
     */
    public function getPoints(): array
    {
        return $this->points;
    }

    public function getVector(string $name): Vector
    {
        $key = preg_replace('/\D+/', '', $name);
        if (strlen($key) !== 2 || strpos($key, '0') !== false) {
            throw new InvalidArgumentException("Only accepts combination that lead to 2 digits 1-9");
        }

        /** @var array<int, Point> */
        $points = array_map(fn($a) => $this->points[(int) $a], str_split($key));

        return Vector::from(reset($points), end($points));
    }

    /**
     * Summary of findTransform
     * @param array<string, Vector> $ref
     * @return Transform
     */
    public function findTransform(array $ref): Transform
    {
        foreach(Transform::cases() as $case) {
            $result = match($case) {
                Transform::NONE => $this->findTransformNONE($ref),
                Transform::ROTATE_90AC => $this->findTransformROTATE_90AC($ref),
                Transform::ROTATE_90C => $this->findTransformROTATE_90C($ref),
                Transform::ROTATE_180 => $this->findTransformROTATE_180($ref),
                Transform::FLIP_X => $this->findTransformFLIP_X($ref),
                Transform::FLIP_Y => $this->findTransformFLIP_Y($ref),
                Transform::SWAP_XY => $this->findTransformSWAP_XY($ref),
            };
            if ($result) return $case;
        }

        throw new LogicException("Cannot transform the grid to find our orignal v12, v13 or v23 reference vectors");
    }

    public function findTransformNONE(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function findTransformROTATE_90AC(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->rotate90AntiClockwise()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function findTransformROTATE_90C(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->rotate90Clockwise()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function findTransformROTATE_180(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->rotate180()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function findTransformFLIP_X(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->flipX()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function findTransformFLIP_Y(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->flipY()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }

    public function transformGrid(Transform $t): LightGrid
    {
        $origin = new Point(0,0);
        $t_points = array_map(function($point) use ($origin, $t) {
            $v = Vector::from($origin, $point);
            $v = match($t) {
                Transform::NONE => $v,
                Transform::ROTATE_90AC => $v->rotate90AntiClockwise(),
                Transform::ROTATE_90C => $v->rotate90Clockwise(),
                Transform::ROTATE_180 => $v->rotate180(),
                Transform::FLIP_X => $v->flipX(),
                Transform::FLIP_Y => $v->flipY(),
                Transform::SWAP_XY => $v->swapXY(),
            };
            return new Point($v->x, $v->y);
        }, $this->points);

        return new LightGrid($t_points);
    }

    public function findTransformSWAP_XY(array $ref): bool
    {
        $transform = [];
        foreach($ref as $k => $v) {
            $transform[$k] = $v->toKey() === $this->getVector($k)->swapXY()->toKey();
        }
        return array_all($transform, fn($res) => $res === true);
    }
}

enum Reference {
    case GRID;
    case CENTER_LIGHT;
}

enum Tag {
    case OPPOSITE;
    case CORNER;
}

enum Transform {
    case NONE;
    case ROTATE_90AC;
    case ROTATE_90C;
    case ROTATE_180;
    case FLIP_X;
    case FLIP_Y;
    case SWAP_XY;
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
