<?php

namespace Pack\Status\Check\Php;

use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\IniValue;

/**
 * Room left in the realpath cache (its size and ttl are php.ini settings:
 * list them in pack_status.php_ini)
 *
 * https://symfony.com/doc/current/performance.html
 * https://tideways.com/profiler/blog/how-does-the-php-realpath-cache-work-and-how-to-configure-it
 */
final class RealpathCacheCheck implements CheckInterface
{
    /** typical entry size is roughly 100-200 bytes */
    private const TYPICAL_ENTRY_SIZE = 150;

    public static function getGroup(): string
    {
        return 'php';
    }

    public function run(): array
    {
        $remaining = IniValue::toBytes((string) \ini_get('realpath_cache_size')) - realpath_cache_size();

        if ($remaining < 50 * self::TYPICAL_ENTRY_SIZE) {
            return ["realpath cache low (remaining {$remaining} bytes)"];
        }

        return [];
    }
}
