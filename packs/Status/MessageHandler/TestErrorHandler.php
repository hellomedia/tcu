<?php

namespace Pack\Status\MessageHandler;

use Exception;
use Pack\Status\Message\TestError;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * See MessengerCheckController::checkError()
 */
#[AsMessageHandler()]
final class TestErrorHandler
{
    public function __invoke(TestError $message): void
    {
        throw new Exception('This is a test exception throw inside the queue');
    }
}
