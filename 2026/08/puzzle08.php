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
        // if (Logger::$should_log) $this->initLogs([]);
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
        $pp = PasswordParser::from($this->parser->getInput());
        echo sprintf("Part 1: %s\n", $pp->getPassword());

        $pp->setWithPadding(true);
        echo sprintf("Part 2: %s\n", $pp->getPassword());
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

class PasswordParser
{
    public const string POSITION_START_PADDING = "100000000000000";
    public const int MIN_REQUIRED_STEPS_WITH_PADDING = 14142137;

    private ?string $password = null;
    private readonly int $seed_length;
    private bool $with_padding = false;

    private function __construct(
        private string $seed,
        private int $passwordStart,
        private int $passwordLength
    ) {
        $this->seed_length = strlen($seed);
    }

    private function encrypt(string $encrypted, int $min_length, int $depth = 1): string
    {
        if ($depth <= 0) throw new InvalidArgumentException("Depth ($depth) can only be a positive integer");

        if ($depth === 1) {
            $encrypted = "{$this->seed}";
        }

        // echo sprintf("f(%d): %d | $encrypted\n", $depth, strlen($encrypted));
        if (strlen($encrypted) < $min_length) {
            $padding = substr($encrypted, $depth - 1, $depth);
            $encrypted.= str_split($padding)
                |> (fn($arr) => array_reverse($arr))
                |> (fn($arr) => implode("", $arr));
            return $this->encrypt($encrypted, $min_length, $depth + 1);
        }

        return $encrypted;
    }

    public static function from(array $input): PasswordParser
    {
        if (count($input) !== 3) throw new InvalidArgumentException("Invalid seed format");

        $seed = preg_match("/^Seed: ([a-z0-9]+)$/", trim($input[0]), $matches)
            ? $matches[1] : null;
        $pw_start = preg_match("/^Password start: (\d+)$/", trim($input[1]), $matches)
            ? (int) $matches[1] : null;
        $pw_len = preg_match("/^Password length: (\d+)$/", trim($input[2]), $matches)
            ? (int) $matches[1] : null;
        if ($seed === null || $pw_start === null || $pw_len === null) throw new InvalidArgumentException("Invalid input format");
        if (strlen($seed) === 0) throw new InvalidArgumentException("Seed cannot be empty");

        return new PasswordParser($seed, $pw_start, $pw_len);
    }

    private function getPasswordCharAt(int $p): string
    {
        while($p > $this->seed_length) {
            $nb = $this->getRequiredSteps($p);
            $p = $this->getEncryptionLengthAtStep($nb+1) - 1 - $p;
        }

        return $this->seed[$p-1];
    }

    public function getEncryptionLengthAtStep(int $n): int
    {
        return $this->seed_length + (int) ($n * ($n - 1) / 2);
    }

    public function getEncryptionMinLength(): int
    {
        return $this->getPasswordStart() + $this->passwordLength;
    }

    public function getMinStep(): int
    {
        return $this->with_padding ? self::MIN_REQUIRED_STEPS_WITH_PADDING : 1;
    }

    public function getPassword(): ?string
    {
        if ($this->with_padding === true) return $this->getPasswordWithPadding();

        $min_length = $this->getEncryptionMinLength();
        $encrypted = $this->encrypt("", $min_length, 1);
        $this->password = substr($encrypted, $this->passwordStart-1, $this->passwordLength);
        return $this->password;
    }

    public function getPasswordLength(): int
    {
        return $this->passwordLength;
    }

    private function getPasswordStart(): int
    {
        return $this->with_padding ? self::POSITION_START_PADDING + $this->passwordStart : $this->passwordStart;
    }

    private function getPasswordWithPadding(): string
    {
        $pwd = '';
        for($i = $this->getPasswordStart(); $i < $this->getPasswordStart() + $this->passwordLength; $i++) {
            $pwd.= $this->getPasswordCharAt($i);
        }

        return $pwd;
    }

    public function getRequiredSteps(int $length): int
    {
        if ($this->with_padding === false) {
            $required_length = $this->getEncryptionMinLength();
            $step = $this->getMinStep();
            while($this->getEncryptionLengthAtStep($step) < $required_length) {
                $step++;
            }
        }

        // ^^ too slow extract from quadratic equation
        $length_without_seed = $length - $this->seed_length;
        $required_steps = (int) ceil((1.0 + sqrt(1.0 + 8.0 * $length_without_seed)) / 2.0);

        return $required_steps;
    }

    public function getSeed(): string
    {
        return $this->seed;
    }

    public function setWithPadding(bool $wp): void
    {
        $this->with_padding = $wp;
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
