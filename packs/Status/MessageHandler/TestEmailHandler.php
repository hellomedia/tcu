<?php

namespace Pack\Status\MessageHandler;

use Pack\Status\Mailer\StatusMailer;
use Pack\Status\Message\TestEmail;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * See MessengerCheckController::checkEmail()
 */
#[AsMessageHandler()]
final class TestEmailHandler
{
    public function __construct(
        private StatusMailer $mailer,
    ) {
    }

    public function __invoke(TestEmail $message): void
    {
        $this->mailer->sendTestEmail(
            recipient: $message->getRecipient(),
            subject: $message->getSubject()
        );
    }
}
