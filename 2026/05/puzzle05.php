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
        $fm = FancyMikroboelgeovn::from($this->parser->getInput());
        $fm->findReachableNumbersWithin(3);
        echo sprintf("Part 1: %d\n", $fm->getReachableNumbersSum());
        $fe = new FancyExplorer($fm);
        $fe->explore();
        echo sprintf("Part 2: %d\n", $fe->getAllDigitsSum());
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

class FancyMikroboelgeovn
{
    public const string DISPLAY_INIT = "0";
    public const int DISPLAY_DIGIT_LIMIT = 4;

    private string $display;
    public readonly int $buttons_count;

    /** @var array<string, ButtonSequence> */
    private array $button_combinations;
    private array $reachable_numbers;

    private function __construct(
        /** @var array<int, FancyButton> */
        public array $buttons,
        public readonly int $display_digit_limit,
    ) {
        $this->buttons_count = count($this->buttons);
        $this->button_combinations = [];
        $this->reachable_numbers = [];
        $this->clearDisplay();
    }

    private function actionAppendDigit(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::APPEND_DIGIT) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplay() !== self::DISPLAY_INIT
            ? $this->getDisplay()
            : '';
            $operand = (string) $button->operands[0];
            $result = trim("$display$operand") |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] %d = CONCAT('%s', '%s')", __METHOD__, $result, $display, $operand), true);
        $this->setDisplay($result);
    }

    private function actionBackspace(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::BKSP) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplay();
        $parts = str_split($display);
        array_pop($parts);
        if (empty($parts)) array_push($parts, self::DISPLAY_INIT);
        $result = implode("", $parts) |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] %s = BKSP(%s)", __METHOD__, $result, $display), true);
        $this->setDisplay($result);
    }

    private function actionConvertToOctal(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::OCT) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplayNumericValue();
        $result = decoct($display) |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] %s = OCT(%d)", __METHOD__, $result, $display), true);
        $this->setDisplay($result);
    }

    private function actionDivideDisplay(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::DIV_NUM) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplayNumericValue();
        $operand = (int) $button->operands[0];
        if ($operand === 0) {
            throw new DivisionByZeroError('Cannot divide by 0');
        }

        $result = ((string) intdiv($display, $operand)) |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] %d = %d / %d", __METHOD__, $result, $display, $operand), true); 
        $this->setDisplay($result);
    }

    private function actionMultiplyDisplay(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::MULTI_NUM) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplayNumericValue();
        $operand = (int) $button->operands[0];
        $result  = ((string) ($display * $operand)) |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] %d = %d * %d", __METHOD__, $result, $display, $operand), true); 
        $this->setDisplay($result);
    }

    private function actionSwapDigitsOnDisplay(FancyButton $button): void
    {
        if ($button->fancy_action !== FancyAction::SWAP_DIGITS) {
            throw new InvalidArgumentException("Wrong button parameter action: {$button->fancy_action->value}");
        }

        $display = $this->getDisplay();
        if (count($button->operands) !== 2) {
            throw new LengthException("Swap operation requires 2 operands");
        }
        if (strlen((string) $button->operands[0]) !== 1) {
            throw new LogicException("Swap operation source operand should be a digit");
        }
        if (strlen((string) $button->operands[1]) !== 1) {
            throw new LogicException("Swap operation destination operand should be a digit");
        }

        $operand_src = (string) $button->operands[0];
        $operand_dst = (string) $button->operands[1];
        $result = str_replace($operand_src, $operand_dst, $display) |> $this->validateResult(...);
        Logger::log('calc', sprintf("[%s] swap(%s, %s -> %s)", __METHOD__, $result, $display, $operand_src, $operand_dst), true); 
        $this->setDisplay((string) $result);
    }

    public function buildButtonCombinations(int $limit = 3): Generator
    {
        $this->clearButtonCombinations();

        // valid combinations must start with inputs to get other values than 0
        $valid_start_btns = array_filter(
            $this->buttons,
            function($btn) {
                $is_valid = false;
                if ($btn->fancy_action === FancyAction::APPEND_DIGIT && $btn->operands[0] !== 0) {
                    $is_valid = true;
                }

                if ($btn->fancy_action === FancyAction::SWAP_DIGITS && $btn->operands[0] === 0 && $btn->operands[1] !== 0) {
                    $is_valid = true;
                }

                return  $is_valid;
            }
        );
        if (empty($valid_start_btns)) {
            $error_msg = "Cannot build sequence that lead to other than 0\n";
            $error_msg.= "without [A] or [0->B] buttons";
            throw new LogicException($error_msg);
        }

        if ($limit < 1) {
            throw new LogicException("There must be at least 1 button in the sequence, limit must be >= 1");
        }

        foreach($valid_start_btns as $index => $button) {
            foreach($this->generateButtonSequences($limit - 1) as $combination) {
                $this->button_combinations[] = new ButtonSequence([$index, ...$combination]);
                yield end($this->button_combinations);
            }
        }

        return;
    }

    private function clearButtonCombinations(): void
    {
        $this->button_combinations = [];
    }

    public function clearDisplay(): void
    {
        $this->setDisplay(self::DISPLAY_INIT);
    }

    public function findReachableNumbersWithin(int $max_button_presses = 3): void
    {
        $this->reachable_numbers = [];
        $this->reachable_numbers[0] = '';
        /** @var ButtonSequence $sequence */
        foreach($this->buildButtonCombinations($max_button_presses) as $sequence) {
            $this->clearDisplay();
            $current_sequence = [];
            foreach($sequence->getButtons() as $btn_index) {
                $this->pressButton($btn_index);
                $current_sequence[] = $this->buttons[$btn_index]->__toString();
                $display_value = $this->getDisplayNumericValue();
                if (!isset($this->reachable_numbers[$display_value])) {
                    $this->reachable_numbers[$display_value] = implode(" ", $current_sequence);
                }
            }
        }

        ksort($this->reachable_numbers, SORT_NUMERIC);
    }

    public function getDisplay(): string
    {
        return $this->display;
    }

    public function getDisplayDigitLimit(): int
    {
        return $this->display_digit_limit;
    }

    public function getDisplayNumericValue(): int
    {
        return (int) $this->display;
    }

    public function getReachableNumbers(): array
    {
        return $this->reachable_numbers;
    }

    public function getReachableNumbersSum(): int
    {
        return array_reduce(
            array_keys($this->reachable_numbers),
            fn($carry, $value) => $carry + $value,
            0
        );
    }

    public function getValidStartButtons(): array
    {
        return array_filter(
            $this->buttons,
            function($btn) {
                $is_valid = false;
                if ($btn->fancy_action === FancyAction::APPEND_DIGIT && $btn->operands[0] !== 0) {
                    $is_valid = true;
                }

                if ($btn->fancy_action === FancyAction::SWAP_DIGITS && $btn->operands[0] === 0 && $btn->operands[1] !== 0) {
                    $is_valid = true;
                }

                return  $is_valid;
            }
        );
    }

    private function generateButtonSequences(int $nb_presses): Generator
    {
        if ($this->buttons_count === 0 || $nb_presses <= 0) {
            yield [];
            return;
        }

        $nb_generated = 0;
        $limit = pow($this->buttons_count, $nb_presses);
        $sequence = array_fill(0, $nb_presses, 0);
        while ($nb_generated < $limit) {
            if ($nb_generated < $limit) {
                $nb_generated++;
                yield $sequence;
            }

            if ($nb_generated < $limit) {
                $index = $nb_presses - 1;
                while ($index >= 0) {
                    // yield next button press
                    $sequence[$index]++;
                    if ($sequence[$index] < $this->buttons_count) break;
    
                    // reset
                    $sequence[$index] = 0;
                    $index--;
                }
            }
        }
    }

    public function pressButton(int $index): void
    {
        if (clamp($index, min: 0, max: $this->buttons_count) !== $index) {
            throw new \InvalidArgumentException(sprintf(
                "Invalid button option ([0 - %d]): %d",
                $this->buttons_count,
                $index
            ));
        }

        $btn = $this->buttons[$index];
        match($btn->fancy_action) {
            FancyAction::APPEND_DIGIT => $this->actionAppendDigit($btn),
            FancyAction::MULTI_NUM => $this->actionMultiplyDisplay($btn),
            FancyAction::DIV_NUM => $this->actionDivideDisplay($btn),
            FancyAction::SWAP_DIGITS => $this->actionSwapDigitsOnDisplay($btn),
            FancyAction::OCT => $this->actionConvertToOctal($btn),
            FancyAction::BKSP => $this->actionBackspace($btn),
            default => true,
        };
    }

    public function setDisplay(string $d): void
    {
        if (empty($d)) $d = self::DISPLAY_INIT;
        if (!is_numeric($d)) throw new \InvalidArgumentException("Display must be numeric: $d");

        $this->display = $this->validateResult($d);
    }

    private function validateResult(string $result): string
    {
        return strlen($result) <= $this->getDisplayDigitLimit()
            ? $result
            : $this->getDisplay();
    }

    public static function from(
        /** @var array<int, string> */
        array $args,
        int $display_limit = self::DISPLAY_DIGIT_LIMIT,
    ): static {
        if (count($args) !== 1) {
            throw new InvalidArgumentException('Fancy microwaves only have 1 line input');
        }

        /** @var ?array<int, FancyButton> $btns */
        $btns = array_reduce(
            explode(' ', $args[0]),
            function ($carry, $item) {
                $btn = FancyButton::from($item);
                $carry[] = $btn;
                return $carry;
            },
            []
        );

        if ($btns === null) {
            throw new InvalidArgumentException('Fancy microwaves must have buttons');
        }

        $classname = __CLASS__;
        return new $classname($btns, $display_limit);
    }
}

class FancyButton
{
    public const string REGEX_DIGIT = '/^\[(\d)\]$/';
    public const string REGEX_MULTI = '/^\[\*(\d+)\]$/';
    public const string REGEX_DIV = '/^\[\/(\d+)\]$/';
    public const string REGEX_SWAP = '/^\[(\d)->(\d)\]$/';
    public const string REGEX_OCT = '/^\[oct]$/';
    public const string REGEX_BKSP = '/^\[bksp]$/';

    private function __construct(
        public FancyAction $fancy_action,
        /** @var array<int> */
        public array $operands = [],
    ) {}

    public function __toString(): string
    {
        return match ($this->fancy_action) {
            FancyAction::APPEND_DIGIT => sprintf("[%d]", $this->operands[0]),
            FancyAction::MULTI_NUM => sprintf("[*%d]", $this->operands[0]),
            FancyAction::DIV_NUM => sprintf("[/%d]", $this->operands[0]),
            FancyAction::SWAP_DIGITS => sprintf("[%d->%d]", $this->operands[0], $this->operands[1]),
            FancyAction::OCT => '[oct]',
            FancyAction::BKSP => '[bksp]',
        };
    }

    /**
     * Creates a Fancy button from parsing input $key
     *
     * @param string $key
     * @throws InvalidArgumentException when the input is invalid
     * @return FancyButton
     */
    public static function from(string $key): FancyButton
    {
        $lkey = mb_strtolower($key);
        if (preg_match(self::REGEX_DIGIT, $lkey, $matches)) {
            return new FancyButton(FancyAction::APPEND_DIGIT, [(int) $matches[1]]);
        }

        if (preg_match(self::REGEX_MULTI, $lkey, $matches)) {
            return new FancyButton(FancyAction::MULTI_NUM, [(int) $matches[1]]);
        }

        if (preg_match(self::REGEX_DIV, $lkey, $matches)) {
            if ($matches[1] === 0) {
                throw new DivisionByZeroError('Cannot divide by 0');
            }

            return new FancyButton(FancyAction::DIV_NUM, [(int) $matches[1]]);
        }

        if (preg_match(self::REGEX_SWAP, $lkey, $matches)) {
            return new FancyButton(FancyAction::SWAP_DIGITS, [(int) $matches[1], (int) $matches[2]]);
        }

        if (preg_match(self::REGEX_OCT, $lkey)) {
            return new FancyButton(FancyAction::OCT);
        }

        if (preg_match(self::REGEX_BKSP, $lkey)) {
            return new FancyButton(FancyAction::BKSP);
        }

        throw new InvalidArgumentException("Cannot parse fancy button: $key");
    }
}

enum FancyAction: string
{
    case APPEND_DIGIT = '[A]';
    case MULTI_NUM = '[*A]';
    case DIV_NUM = '[/A]';
    case SWAP_DIGITS = '[A->B]';
    case OCT = '[oct]';
    case BKSP = '[bksp]';
}

class FancyExplorer
{
    /** @var array<int, bool> */
    public array $all_possible_digits;

    public function __construct(public FancyMikroboelgeovn $fm)
    {
        $this->all_possible_digits = [];
    }

    public function addDigit(int $digits): bool
    {
        if(!isset($this->all_possible_digits[$digits])) {
            $this->all_possible_digits[$digits] = true;
            return true;
        }

        return false;
    }

    public function explore(): void
    {
        $unexplored = [];
        $start_buttons = $this->fm->getValidStartButtons();
        foreach ($start_buttons as $index => $btn) {
            $this->fm->setDisplay(FancyMikroboelgeovn::DISPLAY_INIT);
            $this->fm->pressButton($index);
            $result = $this->fm->getDisplayNumericValue();
            if ($this->addDigit($result)) {
                $unexplored[] = $result;
            }
        }

        $buttons = range(0, $this->fm->buttons_count - 1);
        while (count($unexplored) > 0) {
            $current = array_shift($unexplored);
            foreach($buttons as $index) {
                $this->fm->setDisplay((string) $current);
                $this->fm->pressButton($index);
                $result = $this->fm->getDisplayNumericValue();
                if (
                    $result > 0 &&
                    !in_array(haystack: $unexplored, needle: $result) &&
                    $this->addDigit($result)
                ) {
                    $unexplored[] = $result;
                }
            }
        }
    }

    public function getAllDigitsSum(): int
    {
        return array_reduce(
            array_keys($this->all_possible_digits),
            fn($carry, $digit) => $carry + $digit,
            0
        );
    }
}

class ButtonSequence
{
    private readonly string $name;

    public function __construct(
        /** @var array<int> */
        public array $buttons
    ) {
        $name = array_reduce(
            $this->buttons,
            function($carry, $item) {
                array_push($carry, (string) $item);
                return $carry;
            }, []
        );
        $this->name = implode('_', $name);
    }

    /** @return array<int, int> */
    public function getButtons(): array { return $this->buttons; }

    public function getName(): string { return $this->name; }
}

try {
    $default = Main::DEFAULT_INPUT;
    $args = isset($argv[1]) ? array_slice($argv, 1) : array($default);

    $main = new Main($args);
    $main->run();
} catch (Throwable $e) {
    die(sprintf('Error (%d): %s%s%s', $e->getLine(), $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
}
