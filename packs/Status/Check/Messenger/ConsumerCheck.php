<?php

namespace Pack\Status\Check\Messenger;

use Doctrine\ORM\EntityManagerInterface;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\Issue;
use Pack\Status\Entity\TestMessageLog;
use Pack\Status\Message\TestMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Throwable;

/**
 * The queue is consumed: sends a TestMessage to pack_status.messenger_transport
 * and waits up to 10 seconds for a worker to handle it (TestMessageHandler
 * records it as a TestMessageLog)
 *
 * /_check/messenger/consumer: ping it in the uptime monitor.
 */
final class ConsumerCheck implements CheckInterface
{
    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private MessageBusInterface $bus,
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'pack_status.messenger_transport')]
        private string $transport,
    ) {
    }

    public static function getGroup(): string
    {
        return 'messenger/consumer';
    }

    public function run(): array
    {
        $message = new TestMessage();

        try {
            $this->bus->dispatch($message, [new TransportNamesStamp([$this->transport])]);
        } catch (Throwable $e) {
            return [new Issue("cannot write to queue {$this->transport}", $e)];
        }

        for ($i = 0; $i < self::TIMEOUT_SECONDS * 10; ++$i) {
            usleep(100000);

            if ($this->entityManager->getRepository(TestMessageLog::class)->count(['messageId' => $message->getId()]) > 0) {
                return [];
            }
        }

        return [\sprintf('message in queue %s not processed after %d seconds, is the queue being consumed?', $this->transport, self::TIMEOUT_SECONDS)];
    }
}
