<?php

declare(strict_types=1);
namespace Grk\IO;

class Logger
{
    public static ?string $logger = null;
    public static bool $should_log = true;

    public static function log(string $message, mixed $content, bool $append = false)
    {
        if (!static::$should_log) return;

        $debug = \str_replace('    ', ' ', \print_r($content, true));
        $filepath = trim(\sprintf('%s-%s', $message, static::$logger ?? ''), '- ');
        if ($append) {
            \file_put_contents($filepath, $debug . PHP_EOL, FILE_APPEND | LOCK_EX);            return;
        }

        \file_put_contents($filepath, $debug);
    }

    public static function sudoLog(string $message, mixed $content, bool $append = false)
    {
        $previous_log_state = static::$should_log;
        static::$should_log = true;
        static::log($message, $content, $append);
        static::$should_log = $previous_log_state;
    }

    public static function toggleIf(bool $current_status): bool
    {
        $changed = false;
        if (self::$should_log === $current_status) {
            self::$should_log = !self::$should_log;
            $changed = true;
        }

        return $changed;
    }
}