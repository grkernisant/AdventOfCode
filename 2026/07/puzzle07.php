<?php

declare(strict_types=1);
error_reporting(E_ALL);
require_once __DIR__ . '/../utils.php';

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
        if (Logger::$should_log) $this->initLogs(['']);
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
        $parsed = InstructionsParser::parse($this->parser->getInput());
        $ir = new InstructionsRunner($parsed);
        $ir->run();

        echo sprintf("Part 1: %s\n", trim(Location::get('SHOVEL')->getPosition()?->toKey() ?? "", '()'));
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

class InstructionsParser
{
    /**
     * Summary of parse
     * @param array<int, string> $input
     * @return array<int, ParsedInstruction>
     */
    public static function parse(array $input): array
    {
        /**
         * @var array<int, ParsedInstruction>
         */
        $parsed = [];

        foreach ($input as $line) {
            $l = trim($line);
            if (preg_match(AbsoluteLocationInstruction::getRegex(), $l, $matches)) {
                $ins = new AbsoluteLocationInstruction($l, $matches);
                $parsed[] = new ParsedInstruction($ins);
            } else if (preg_match(RelativeLocationInstruction::getRegex(), $l, $matches)) {
                $ins = new RelativeLocationInstruction($l, $matches);
                $parsed[] = new ParsedInstruction($ins);
            } else if (preg_match(BetweenLocationInstruction::getRegex(), $l, $matches)) {
                $ins = new BetweenLocationInstruction($l, $matches);
                $parsed[] = new ParsedInstruction($ins);
            }
        }

        return $parsed;
    }
}

class InstructionsRunner
{
    public function __construct(
        /** @var array<int, ParsedInstruction>*/
        private array $instructions
    ) {
        if ($this->createLocations() === false) {
            throw new LogicException("404 - INSTRUCTIONS_NOT_FOUND");
        }
    }

    private function createLocations(): bool
    {
        $this->instructions = array_values(array_filter($this->instructions, fn($i) => $i instanceof ParsedInstruction));

        if (count($this->instructions) === 0) return false;
        Dispatcher::clear();
        Location::clear();

        foreach($this->instructions as $ins) {
            $parsed = $ins->getParsed();
            $depends_on = $parsed->getDependsOn();
            $name = $parsed->getLocationName();
            $position = $parsed->getLocationPosition();

            $location = Location::create(name: $name, position: $position, depends_on: $depends_on);
            if (
                ($parsed instanceof RelativeLocationInstruction || $parsed instanceof BetweenLocationInstruction) &&
                method_exists($parsed, 'onLocationDataReady')
            ) {
                Dispatcher::register('LocationDataReadyEvent', [$parsed, 'onLocationDataReady']);
            }

            if (method_exists($location, 'onLocationDataReady')) {
                Dispatcher::register('LocationDataReadyEvent', [$location, 'onLocationDataReady']);
            }
        }

        return true;
    }

    /**
     * @param ItemStatus | InstructionType | null $filter
     * @return array<int, ParsedInstruction>
     */
    public function getInstructions(ItemStatus | InstructionType | string | null $filter = null): array
    {
        $ins = $this->instructions;
        if ($filter === null) return $ins;

        $ins_filtered = array_filter(
            $ins,
            function ($i) use ($filter) {
                if ($filter instanceof ItemStatus) {
                    return $i->getParsed()->getStatus() === $filter;
                } elseif ($filter instanceof InstructionType) {
                    return $i->getParsed()->getInstructionType() === $filter;
                } elseif (is_string($filter)) {
                    return $i->getParsed()->getLocationName() === $filter;
                }

                return false;
            }
        );
        return $ins_filtered;
    }

    public function run(): void
    {
        do {
            $location_ready = array_filter(
                Location::get(),
                fn($loc) => $loc->isReady()
            );
            Logger::log('', sprintf("Found %d locations to run", count($location_ready)), true);
            foreach($location_ready as $loc) $loc->run();

            // breath?
            // usleep(2000);
        } while (count($location_ready) > 0);
    }
}

class ParsedInstruction
{
    public function __construct(
        private AbsoluteLocationInstruction|RelativeLocationInstruction|BetweenLocationInstruction $parsed
    ) {}

    public function getParsed(): AbsoluteLocationInstruction|RelativeLocationInstruction|BetweenLocationInstruction
    {
        return $this->parsed;
    }
}

abstract class Instruction implements DependableInterface
{
    public const string REGEX = '/^(.+)$/';

    protected readonly InstructionType $instruction_type;
    protected ItemStatus $status = ItemStatus::CREATED;

    protected string $location_name = "";
    protected ?Point $location_position = null;

    public function __construct(
        protected readonly string $message,
        /** @var array<int, string> */
        array $matches,
    ) {
        $this->parse($matches);
    }

    final public function dispatch(Event $event): void
    {
        Dispatcher::broadcast($event);
    }

    final public function dispatchLocationDataReadyEvent(Point $position): void
    {
        $loc_data_event = new LocationDataReadyEvent($this->getLocationData($position));
        $this->dispatch($loc_data_event);
    }

    abstract public function getDependsOn(): array;

    final public function getInstructionType(): InstructionType
    {
        return $this->instruction_type;
    }

    final public function getLocationName(): string
    {
        return $this->location_name;
    }

    final public function getLocationData(Point $position): mixed
    {
        $loc_data = new LocationData(name: $this->getLocationName(), position: $position);
        return $loc_data->jsonSerialize();
    }

    final public function getLocationPosition(): ?Point
    {
        return $this->location_position;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public static function getRegex(): string
    {
        return static::REGEX;
    }

    final public function getStatus(): ItemStatus
    {
        return $this->status;
    }

    public function hasPositionData($d): bool
    {
        return is_object($d) && isset($d->x) && is_numeric($d->x) && isset($d->y) && is_numeric($d->y);
    }

    abstract public function parse(/** @param array<string> */ array $matches): void;

    final public function setLocationName(string $ln): void
    {
        $this->location_name = $ln;
    }

    final public function setLocationPosition(?Point $lp): void
    {
        $this->location_position = $lp;
    }

    final public function setStatus(ItemStatus $s): void 
    {
        if ($s->value > $this->status->value) {
            $this->status = $s;
        }
    }
}

class AbsoluteLocationInstruction extends Instruction
{
    public const string REGEX = '/^([A-Z]+) is at (\d+),(\d+)$/';

    public function __construct(
        string $message,
        /** @var array<int, string> */
        array $matches,
    ) {
        parent::__construct($message, $matches);
        $this->instruction_type = InstructionType::LOCATION_ABSOLUTE;
        $this->setStatus(ItemStatus::READY);
    }

    public function __toString(): string
    {
        return sprintf(
            "AbsoluteLocationInstruction(name: %s, position: %s, status: %s)",
            $this->getLocationName(),
            $this->getLocationPosition->toKey(),
            $this->getStatus()->name
        );
    }

    /** @return array<int, string> */
    public function getDependsOn(): array
    {
        return [];
    }

    public function parse(array $matches): void
    {
        $this->setLocationName($matches[1]);
        $this->setLocationPosition(new Point((int) $matches[2], (int) $matches[3]));
    }
}

class RelativeLocationInstruction extends Instruction
{
    public const string REGEX = '/^([A-Z]+) is (\+|-)(\d+),(\+|-)(\d+) from ([A-Z]+)$/';

    private Vector $vector;
    private string $origin;

    public function __construct(
        string $message,
        /** @var array<int, string> */
        array $matches,
    ) {
        parent::__construct($message, $matches);
        $this->instruction_type = InstructionType::LOCATION_RELATIVE;
        $this->setStatus(ItemStatus::PENDING);
    }

    public function __toString(): string
    {
        return sprintf(
            "RelativeLocationInstruction(name: %s, vector: %s, origin: %s, status: %s)",
            $this->getLocationName(),
            $this->vector->toKey(),
            $this->getOrigin(),
            $this->getStatus()->name
        );
    }

    /** @return array<int, string> */
    public function getDependsOn(): array
    {
        return [$this->origin];
    }

    public function getVector(): Vector
    {
        return $this->vector;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function onLocationDataReady(LocationDataReadyEvent $event): void
    {
        if ($this->getStatus() === ItemStatus::DATA_READY) return;

        $data = $event->getData();
        if ($data->name === $this->getOrigin() && isset($data->position) && $this->hasPositionData($data->position)) {
            $this->setStatus(ItemStatus::DATA_READY);
            $origin_position = new Point(x: $data->position->x, y: $data->position->y);
            $loc_pos = $origin_position->addVector($this->vector);
            $this->setLocationPosition($loc_pos);
            $this->dispatchLocationDataReadyEvent($loc_pos);
        }
    }

    public function parse(array $matches): void
    {
        $this->location_name = $matches[1];
        $x = ($matches[2] === '-' ? -1 : 1) * (int) $matches[3];
        $y = ($matches[4] === '-' ? -1 : 1) * (int) $matches[5];
        $this->vector = new Vector($x, $y);
        $this->origin = $matches[6];
    }
}

class BetweenLocationInstruction extends Instruction
{
    public const string REGEX = '/^([A-Z]+) is between ([A-Z]+) and ([A-Z]+)$/';

    private string $lower_boundary;
    private string $upper_boundary;
    private ?Point $lower_position = null;
    private ?Point $upper_position = null;

    public function __construct(
        string $message,
        /** @var array<int, string> */
        array $matches,
    ) {
        parent::__construct($message, $matches);
        $this->instruction_type = InstructionType::LOCATION_BETWEEN;
        $this->setStatus(ItemStatus::PENDING);
    }

    public function __toString(): string
    {
        return sprintf(
            "BetweenLocationInstruction(name: %s, position: %s, lower: %s, upper: %s, status: %s)",
            $this->getLocationName(),
            $this->getLocationPosition()?->toKey() ?? '(null)',
            $this->lower_boundary,
            $this->upper_boundary,
            $this->getStatus()->name
        );
    }

    /** @return array<int, string> */
    public function getDependsOn(): array
    {
        return [$this->lower_boundary, $this->upper_boundary];
    }

    public function getLowerBoundary(): string
    {
        return $this->lower_boundary;
    }

    public function getUpperBoundary(): string
    {
        return $this->upper_boundary;
    }

    public function isDataReady(): bool
    {
        if ($this->lower_position !== null && $this->upper_position !== null) {
            $x = intval(($this->upper_position->getX() + $this->lower_position->getX()) / 2);
            $y = intval(($this->upper_position->getY() + $this->lower_position->getY()) / 2);
            $this->setLocationPosition(new Point($x, $y));
            $this->setStatus(ItemStatus::DATA_READY);
            return true;
        }

        if ($this->lower_position === null || $this->upper_position === null) {
            $this->setStatus(ItemStatus::PENDING);
        }

        return false;
    }

    public function onLocationDataReady(LocationDataReadyEvent $event): void
    {
        if ($this->getStatus() === ItemStatus::DATA_READY) return;

        $data = $event->getData();
        if ($data->name === $this->getLowerBoundary() && isset($data->position) && $this->hasPositionData($data->position)) {
            $this->lower_position = new Point(x: $data->position->x, y: $data->position->y);
        }

        if ($data->name === $this->getUpperBoundary() && isset($data->position) && $this->hasPositionData($data->position)) {
            $this->upper_position = new Point(x: $data->position->x, y: $data->position->y);
        }

        if ($this->isDataReady()) {
            $this->dispatchLocationDataReadyEvent($this->getLocationPosition());
        }
    }

    public function parse(array $matches): void
    {
        $this->location_name = $matches[1];
        $this->lower_boundary = $matches[2];
        $this->upper_boundary = $matches[3];
    }
}

class Location implements BroadcastableInterface
{
    /** @var array<string, Location> */
    private static array $instances = [];

    /** @var array<string, bool> */
    private array $data_ready = [];

    private ItemStatus $status = ItemStatus::CREATED;

    private function __construct(
        private readonly string $name,
        private ?Point $position = null,
        array $depends_on = [],
    ) {
        foreach($depends_on as $d) {
            $this->data_ready[$d] = false;
        }
    }

    public function __toString(): string
    {
        return sprintf(
            "Location(name: %s, position: %s, status: %s)",
            $this->name,
            $this->position?->toKey() ?? '(null)',
            $this->status->name
        );
    }

    final static function clear(): void
    {
        self::$instances = [];
    }

    public static function create(
        string $name,
        ?Point $position = null,
        array $depends_on = [],
    ): Location {
        if (!isset(self::$instances[$name])) {
            self::$instances[$name] = new Location(name: $name, position: $position, depends_on: $depends_on);
        }

        return self::$instances[$name];
    }

    final public function dispatch(Event $event): void
    {
        Dispatcher::broadcast($event);
    }

    public function dispatchLocationDataReadyEvent(): void
    {
        $loc_data_event = new LocationDataReadyEvent($this->getLocationData());
        $this->dispatch($loc_data_event);
    }

    /** @return array<int, Location> | Location | null */
    final public static function get(?string $name = null): array | Location | null
    {
        if ($name === null) return self::$instances;

        return self::$instances[$name] ?? null;
    }

    /** @return array<string, bool> */
    public function getDataReady(): array
    {
        return $this->data_ready;
    }

    public function getLocationData(): mixed
    {
        $loc_data = new LocationData(name: $this->name, position: $this->position);
        return $loc_data->jsonSerialize();
    }

    public function getPosition(): ?Point
    {
        return $this->position;
    }

    public function getStatus(): ItemStatus
    {
        return $this->status;
    }

    public function hasPosition(): bool
    {
        return $this->position instanceof Point;
    }

    public function hasPositionData($d): bool
    {
        return is_object($d) && isset($d->x) && is_numeric($d->x) && isset($d->y) && is_numeric($d->y);
    }

    public function isDataReady(): bool
    {
        if (empty($this->data_ready)) {
            $this->setStatus(ItemStatus::DATA_READY);
            return true;
        }

        $this->setStatus(ItemStatus::PENDING);
        $result = array_all($this->data_ready, fn($dr) => $dr === true);
        if ($result) {
            $this->setStatus(ItemStatus::DATA_READY);
        }

        return $result;
    }

    public function isReady(): bool
    {
        $result = $this->hasPosition() && $this->isDataReady() && $this->getStatus() !== ItemStatus::DONE;
        if ($result) {
            // can only run once
            $this->setStatus(ItemStatus::READY);
        }

        return $result;
    }

    public function onLocationDataReady(LocationDataReadyEvent $event): void
    {
        $data = $event->getData();
        if ($data->name === $this->name && isset($data->position) && $this->hasPositionData($data->position) && $this->position === null) {
            $this->position = new Point($data->position->x, $data->position->y);
        }
        $this->setDataReady($data->name, true);
    }

    private function setDataReady(string $name, bool $ready): void
    {
        if (isset($this->data_ready[$name])) {
            $this->data_ready[$name] = $ready;
        }
    }

    private function setStatus(ItemStatus $s): void
    {
        if ($s->value > $this->status->value) {
            $this->status = $s;
        }
    }

    public function run(): void
    {
        if ($this->isReady() && $this->getStatus() !== ItemStatus::DONE) {
            Logger::log('', sprintf("Running %s", $this), true);

            $this->setStatus(ItemStatus::DONE);
            $this->dispatchLocationDataReadyEvent();
        }
    }
}

class LocationData implements JsonSerializable
{
    public function __construct(public string $name, public Point $position) {}

    public function jsonSerialize(): mixed
    {
        return (object) [
            'name' => $this->name,
            'position' => $this->position->jsonSerialize()
        ];
    }
}
class Event implements JsonSerializable
{
    protected static string $EVENT_TYPE = 'Event';

    public function __construct(public mixed $data = []) {}

    final public function getEventType(): string
    {
        return static::$EVENT_TYPE;
    }

    final public function getData(): mixed
    {
        return $this->data;
    }

    public function jsonSerialize(): mixed
    {
        return (object) ['event_type' => $this->getEventType(), 'data' => $this->getData()];
    }
}

class LocationDataReadyEvent extends Event
{
    protected static string $EVENT_TYPE = 'LocationDataReadyEvent';
}

class Dispatcher implements DispatcherInterface
{
    private static array $listeners = [];

    public static function broadcast(Event $event): void
    {
        Logger::log('', json_encode(['method' => __METHOD__, 'message' => 'Event fired', 'event' => $event]), true);
        if (!isset(self::$listeners[$event->getEventType()])) return;

        foreach(self::$listeners[$event->getEventType()] as $callable) {
            call_user_func($callable, $event);
        }
    }

    public static function clear(): void
    {
        self::$listeners = [];
    }

    public static function getListeners(?string $name = null): ?array
    {
        if ($name === null) return self::$listeners;

        return self::$listeners[$name] ?? null;
    }

    public static function register(string $event_type, mixed $callable): void
    {
        if (is_callable($callable)) {
            if(!isset(self::$listeners[$event_type])) self::$listeners[$event_type] = [];

            self::$listeners[$event_type][] = $callable;
        }
    }
}

Interface BroadcastableInterface
{
    public function dispatch(Event $event): void;
}

Interface DispatcherInterface
{
    /** @return array<int, string> */
    public static function broadcast(Event $event): void;
    public static function register(string $event_type, mixed $callable): void;
}

Interface DependableInterface
{
    /** @return array<int, string> */
    public function getDependsOn(): array;
}

enum ItemStatus: int {
    case CREATED = 0;
    case PENDING = 1;
    case DATA_READY = 2;
    case READY = 3;
    case DONE = 4;
}

enum InstructionType
{
    case LOCATION_ABSOLUTE;
    case LOCATION_RELATIVE;
    case LOCATION_BETWEEN;
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
