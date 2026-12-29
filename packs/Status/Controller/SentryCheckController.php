<?php

namespace Pack\Status\Controller;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Check Sentry by visiting /_check/sentry
 */
#[IsGranted('ROLE_MANUAL_CHECKS')]
class SentryCheckController extends AbstractController
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    #[Route(name: 'sentry_check', path: '/_check/sentry')]
    public function checkSentryLogging(): never
    {
        // test if monolog integration logs to sentry
        $this->logger->error('My test log error from visiting /_check/sentry');

        // test if an uncaught exception logs to sentry
        throw new RuntimeException('My test exception from visiting /_check/sentry');
    }
}
