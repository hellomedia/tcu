<?php

namespace Pack\Status\Message;

use DateTimeImmutable;

/**
 * Written to the queues by the messenger checks (ConsumerCheck, QueueWriteCheck),
 * with a TransportNamesStamp, so it needs no routing. See TestMessageHandler.
 */
final class TestMessage
{
    private DateTimeImmutable $createdAt;
    private string $id;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();

        $this->id = 'test message ' . $this->createdAt->format('Y-m-d H:i:s:v');
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getId(): string
    {
        return $this->id;
    }
}
