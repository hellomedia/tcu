<?php

namespace Pack\Status\EventListener;

use Doctrine\DBAL\Exception\ConnectionException;
use Pack\Status\Check\Issue;
use Pack\Status\Exception\CheckFailedException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The 500 of a failed check: a page listing the issues, instead of the site's error page
 *
 * Also for any other error on a /_check/* url: the site can fail before the check runs (loading the
 * logged-in user, database down) or outside CheckController (/_check/crons). The page then only
 * shows a generic text, the exception is in Sentry and the logs.
 *
 * A listener rather than a try/catch in the controller, so the exception is still reported whatever
 * the project's Sentry setup. Setting the response stops the event, hence the priority, after:
 *  - Sentry's own listener (128)
 *  - Symfony's ErrorListener::logKernelException (0), which logs it: Sentry through Monolog
 * and before ErrorListener::onKernelException (-128), which renders the error page.
 *
 * https://symfony.com/doc/current/reference/events.html#kernel-exception
 *
 * The page has its own Twig, not the project's: a project's Twig globals can query the database
 * (kotmarket's categories), and the page would fail with it, right when it has to report it.
 */
#[AsEventListener(priority: -32)]
final class CheckFailedListener
{
    private const PATH_PREFIX = '/_check/';

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof CheckFailedException) {
            $check = $exception->group;
            $issues = $exception->issues;
            $infos = $exception->infos;
        } elseif ($this->isUnexpected($exception) && str_starts_with($event->getRequest()->getPathInfo(), self::PATH_PREFIX)) {
            $check = substr($event->getRequest()->getPathInfo(), \strlen(self::PATH_PREFIX));
            $issues = [new Issue($exception instanceof ConnectionException ? 'cannot connect to the database' : 'unexpected error')];
            $infos = [];
        } else {
            return;
        }

        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__) . '/templates', 'PackStatus');

        $event->setResponse(new Response(
            (new Environment($loader))->render('@PackStatus/failing.html.twig', [
                'check' => ucfirst($check),
                'issues' => $issues,
                'infos' => $infos,
                'app' => ['request' => $event->getRequest()], // the only global the layout uses
            ]),
            Response::HTTP_INTERNAL_SERVER_ERROR,
        ));
    }

    /**
     * Not a 404, 405... nor a malformed request (Symfony answers 400): these keep their status
     */
    private function isUnexpected(Throwable $exception): bool
    {
        return !$exception instanceof HttpExceptionInterface && !$exception instanceof RequestExceptionInterface;
    }
}
