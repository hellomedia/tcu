<?php

namespace Pack\Status\Check\Opcache;

use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\IniValue;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * OPcache enabled, configured as expected (pack_status.opcache_ini), not full,
 * hitting its cache, preloading what the project expects
 * (pack_status.opcache_preload)
 *
 * https://symfony.com/doc/current/performance.html
 */
final class OpcacheCheck implements CheckInterface
{
    private const MIN_HIT_RATE = 95;

    /**
     * @param array<string, string|int|float|bool> $expectedIni
     * @param string                               $preload     preload script, relative to the project dir ('/config/preload.php'), '' for none.
     *                                                          Mostly unused since php 8.1's inheritance cache:
     *                                                          https://externals.io/message/113091
     */
    public function __construct(
        #[Autowire(param: 'pack_status.opcache_ini')]
        private array $expectedIni,
        #[Autowire(param: 'pack_status.opcache_preload')]
        private string $preload,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
    ) {
    }

    public static function getGroup(): string
    {
        return 'opcache';
    }

    public function run(): array
    {
        $status = \function_exists('opcache_get_status') ? opcache_get_status(false) : false;

        if ($status === false || !$status['opcache_enabled']) {
            return ['opcache not enabled'];
        }

        $issues = [];

        foreach ($this->expectedIni as $setting => $expected) {
            $actual = \ini_get($setting);

            if (!IniValue::matches($actual, $expected)) {
                $issues[] = \sprintf('%s %s (expected %s)', $setting, $actual === false ? 'unknown' : $actual, IniValue::toString($expected));
            }
        }

        if ($status['cache_full']) {
            $issues[] = 'cache full';
        }

        $hitRate = $status['opcache_statistics']['opcache_hit_rate'];

        if ($hitRate < self::MIN_HIT_RATE) {
            $issues[] = \sprintf('hit rate %.1f (expected > %d)', $hitRate, self::MIN_HIT_RATE);
        }

        // php-fpm loads the preload script through the current-release symlink, not the release dir we run from
        $expectedPreload = $this->preload !== '' ? preg_replace('#releases/(\d+)-(\d+)/#', 'current-release/', $this->projectDir) . $this->preload : '';
        $preload = (string) \ini_get('opcache.preload');

        if ($preload !== $expectedPreload) {
            $issues[] = "opcache.preload '{$preload}' (expected '{$expectedPreload}')";
        }

        return $issues;
    }
}
