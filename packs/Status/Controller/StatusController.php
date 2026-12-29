<?php

namespace Pack\Status\Controller;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Pack\Status\Chart\OpCacheChartProvider;
use Pack\Status\Chart\RealpathCacheChartProvider;
use Pack\Status\Cron\CronHealthChecker;
use Pack\Status\Model\OpCacheStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

// Admin routes (EasyAdmin 5): only generated for the controlroom dashboard, so they run inside the
// admin context and are host-restricted to the controlroom. Final names: controlroom_status_*.
#[AdminRoute('/status', name: 'status')]
class StatusController extends AbstractController
{
    public function __construct(
        private ?CronHealthChecker $cronHealthChecker = null, // not registered without cron_jobs
    ) {
    }

    #[AdminRoute('/crons', name: 'crons')]
    public function crons(): Response
    {
        $issues = [];
        $healthy = [];

        foreach ($this->cronHealthChecker?->getJobs() ?? [] as $job) {
            if ($job['since'] !== null) {
                $issues[] = $job;
            } else {
                $healthy[] = $job;
            }
        }

        return $this->render('@PackStatus/crons.html.twig', [
            'issues' => $issues,
            'healthy' => $healthy,
        ]);
    }

    #[AdminRoute('/opcache', name: 'opcache')]
    public function opcache(OpCacheChartProvider $charts): Response
    {
        $opCache = new OpCacheStatus();

        $memoryChart = $charts->getMemoryChart($opCache);
        $keysChart = $charts->getKeysChart($opCache);
        $hitsChart = $charts->getHitsChart($opCache);
        $restartsChart = $charts->getRestartsChart($opCache);

        return $this->render('@PackStatus/opcache.html.twig', [
            'opcache' => $opCache,
            'memory_chart' => $memoryChart,
            'keys_chart' => $keysChart,
            'hits_chart' => $hitsChart,
            'restarts_chart' => $restartsChart,
        ]);
    }

    #[AdminRoute('/realpath_cache', name: 'realpath_cache')]
    public function realpathCache(RealpathCacheChartProvider $charts): Response
    {
        $realpathChart = $charts->getRealpathCacheChart();

        return $this->render('@PackStatus/realpath_cache.html.twig', [
            'realpath_chart' => $realpathChart,
        ]);
    }

    #[AdminRoute('/phpinfo', name: 'phpinfo')]
    public function phpinfo(): Response
    {
        ob_start();
        phpinfo();
        $phpinfo = ob_get_contents();
        ob_end_clean();

        return $this->render('@PackStatus/phpinfo.html.twig', [
            'phpinfo' => $phpinfo,
        ]);
    }
}
