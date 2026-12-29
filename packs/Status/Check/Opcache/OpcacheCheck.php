<?php

namespace Pack\Status\Check\Opcache;

use Pack\Status\Check\InfoCheckInterface;
use Pack\Status\Check\IniValue;
use Pack\Status\Check\Issue;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * OPcache enabled, configured as expected (pack_status.opcache_ini), not full,
 * hitting its cache (pack_status.opcache_min_hit_rate), preloading what the project expects
 * (pack_status.opcache_preload)
 *
 * https://symfony.com/doc/current/performance.html
 */
final class OpcacheCheck implements InfoCheckInterface
{
    /** the hit rate restarts from 0 with php-fpm, so at every deploy: not checked while the cache fills up */
    private const HIT_RATE_DELAY_SECONDS = 600;

    /**
     * @param array<string, string|int|float|bool> $expectedIni
     * @param string                               $preload     preload script, relative to the project dir ('/config/preload.php'), '' for none.
     *                                                          Mostly unused since php 8.1's inheritance cache:
     *                                                          https://externals.io/message/113091
     */
    public function __construct(
        #[Autowire(param: 'pack_status.opcache_ini')]
        private array $expectedIni,
        #[Autowire(param: 'pack_status.opcache_min_hit_rate')]
        private int $minHitRate,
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

        if ($hitRate < $this->minHitRate && !$this->isFillingUp($status['opcache_statistics'])) {
            $issues[] = \sprintf('hit rate %.1f (expected at least %d)', $hitRate, $this->minHitRate);
        }

        // php-fpm loads the preload script through the current-release symlink, not the release dir we run from
        $expectedPreload = $this->preload !== '' ? preg_replace('#releases/(\d+)-(\d+)/#', 'current-release/', $this->projectDir) . $this->preload : '';
        $preload = (string) \ini_get('opcache.preload');

        if ($preload !== $expectedPreload) {
            $issues[] = new Issue('opcache.preload is not the expected script', detail: "'{$preload}', expected '{$expectedPreload}'");
        }

        return $issues;
    }

    /**
     * The hit rate, always: the only way to read php-fpm's from the command line (curl)
     */
    public function getInfos(): array
    {
        $status = \function_exists('opcache_get_status') ? opcache_get_status(false) : false;

        if ($status === false || !$status['opcache_enabled']) {
            return [];
        }

        return [\sprintf(
            'Current hit rate: %.1f%% (minimum %d%%%s)',
            $status['opcache_statistics']['opcache_hit_rate'],
            $this->minHitRate,
            $this->isFillingUp($status['opcache_statistics']) ? ', not checked in the first 10 minutes' : '',
        )];
    }

    /**
     * @param array<string, int|float> $statistics
     */
    private function isFillingUp(array $statistics): bool
    {
        $startedAt = max($statistics['start_time'], $statistics['last_restart_time']); // php-fpm start, or cache reset

        return time() - $startedAt < self::HIT_RATE_DELAY_SECONDS;
    }
}
