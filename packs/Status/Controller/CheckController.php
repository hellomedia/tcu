<?php

namespace Pack\Status\Controller;

use Pack\Status\Check\BlockingCheckInterface;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\InfoCheckInterface;
use Pack\Status\Check\Issue;
use Pack\Status\Exception\CheckFailedException;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Monitoring endpoints: /_check/{group} runs every check of the group
 * (CheckInterface) and answers
 *  - 200 (@PackStatus/ok.html.twig) when everything works
 *  - 500 (@PackStatus/failing.html.twig) listing every issue found: CheckFailedListener renders it from
 *    the CheckFailedException thrown here, once logged and reported to Sentry
 *  - 404 for a group without checks (a feature the project does not use)
 *
 * Ping them in the uptime monitor. The pack's groups keep their own route,
 * so their names and paths stay stable; a project's own group answers on
 * the generic route.
 */
class CheckController extends AbstractController
{
    /**
     * @param iterable<CheckInterface> $checks
     */
    public function __construct(
        #[AutowireIterator(CheckInterface::TAG)]
        private iterable $checks,
    ) {
    }

    #[Route('/_check/php', name: 'php_check', defaults: ['group' => 'php'])]
    #[Route('/_check/opcache', name: 'opcache_check', defaults: ['group' => 'opcache'])]
    #[Route('/_check/database', name: 'database_check', defaults: ['group' => 'database'])]
    #[Route('/_check/messenger/consumer', name: 'messenger_check_consumer', defaults: ['group' => 'messenger/consumer'])]
    // after every other /_check/* route (sentry, oom...), which it would shadow
    #[Route('/_check/{group}', name: 'status_check', requirements: ['group' => '[a-z0-9_-]+'], priority: -10)]
    public function check(string $group): Response
    {
        $ran = 0;
        $issues = [];
        $infos = [];

        foreach ($this->checks as $check) {
            if ($check::getGroup() !== $group) {
                continue;
            }

            ++$ran;

            try {
                $checkIssues = $check->run();

                if ($check instanceof InfoCheckInterface) {
                    $infos = [...$infos, ...$check->getInfos()];
                }
            } catch (Throwable $e) { // a check should catch its own errors: at least name it, and run the others
                $checkIssues = [new Issue((new ReflectionClass($check))->getShortName() . ' crashed', $e)];
            }

            foreach ($checkIssues as $issue) {
                $issues[] = $issue instanceof Issue ? $issue : new Issue($issue);
            }

            if ($checkIssues !== [] && $check instanceof BlockingCheckInterface) {
                break;
            }
        }

        if ($ran === 0) {
            throw new NotFoundHttpException("No check in group '{$group}'");
        }

        if ($issues !== []) {
            // one Sentry issue per group: every group throws from this same line, which Sentry would group together
            if (\function_exists('Sentry\configureScope')) {
                \Sentry\configureScope(static function ($scope) use ($group): void {
                    $scope->setFingerprint(['status-check', $group]);
                });
            }

            throw new CheckFailedException($group, $issues, $infos);
        }

        return $this->render('@PackStatus/ok.html.twig', ['check' => ucfirst($group), 'infos' => $infos]);
    }
}
