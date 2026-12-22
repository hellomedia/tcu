<?php

namespace Pack\Status\Message;

/**
 * Sends a real email from a worker: see MessengerCheckController::checkEmail()
 * and the pack:status:test-email command. Dispatched with a TransportNamesStamp
 * (pack_status.messenger_transport), so it needs no routing.
 */
final class TestEmail
{
    public function __construct(
        private string $recipient,
        private string $subject,
    ) {
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }
}
