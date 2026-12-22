<?php

namespace Pack\Status\Check\Php;

use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\IniValue;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * php.ini settings against the values the project expects (pack_status.php_ini)
 *
 * Catches a php upgrade or a server move that silently reset the
 * configuration (uploads refused past 2M, a short memory_limit...).
 * Sizes compare in bytes, flags as booleans: see IniValue.
 */
final class PhpIniCheck implements CheckInterface
{
    /**
     * @param array<string, string|int|float|bool> $expectedIni
     */
    public function __construct(
        #[Autowire(param: 'pack_status.php_ini')]
        private array $expectedIni,
    ) {
    }

    public static function getGroup(): string
    {
        return 'php';
    }

    public function run(): array
    {
        $issues = [];

        foreach ($this->expectedIni as $setting => $expected) {
            $actual = \ini_get($setting);

            if (!IniValue::matches($actual, $expected)) {
                $issues[] = \sprintf('%s %s (expected %s)', $setting, $actual === false ? 'unknown' : $actual, IniValue::toString($expected));
            }
        }

        return $issues;
    }
}
