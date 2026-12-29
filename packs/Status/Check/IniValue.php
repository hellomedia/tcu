<?php

namespace Pack\Status\Check;

/**
 * Compares php.ini values the way php reads them: "50M" == "52428800",
 * "Off" == "0" == "", "On" == "1"
 */
final class IniValue
{
    public static function matches(string|false $actual, string|int|float|bool $expected): bool
    {
        if ($actual === false) {
            return false; // unknown setting (extension not loaded)
        }

        return self::normalize($actual) === self::normalize(self::toString($expected));
    }

    public static function toString(string|int|float|bool $value): string
    {
        return \is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /**
     * "50M" => 52428800, parsed by php itself
     */
    public static function toBytes(string $size): int
    {
        return ini_parse_quantity($size);
    }

    private static function normalize(string $value): string
    {
        $lower = strtolower(trim($value));

        if (\in_array($lower, ['', '0', 'off', 'false', 'no'], true)) {
            return '0';
        }

        if (\in_array($lower, ['1', 'on', 'true', 'yes'], true)) {
            return '1';
        }

        if (preg_match('/^-?\d+[kmg]?$/', $lower) === 1) {
            return (string) self::toBytes($lower);
        }

        return trim($value);
    }
}
