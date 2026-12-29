<?php

namespace Pack\Status\Check\Messenger;

use Doctrine\DBAL\Connection;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\Issue;
use Pack\Status\Message\TestMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Throwable;

/**
 * Messages can be written to every doctrine queue (detected from the
 * messenger config: nothing to configure, none in dev's sync transports)
 *
 * Part of /_check/database, apart from /_check/messenger/consumer on
 * purpose: that one says the workers are late (queued messages wait,
 * nothing is lost), this one says messages cannot even be queued, so every
 * dispatch fails and its message is LOST (an email never sent, a push
 * never made).
 * Seen 2026-11-18 on kotmarket: PostgreSQL's package was upgraded without a
 * restart, every new connection failed to load plpgsql.so, which the
 * messenger tables' triggers needed, and every dispatch failed for 45 minutes.
 *
 * A real dispatch, inside a transaction rolled back afterwards: the INSERT
 * goes through the whole path a real dispatch takes (serializer, table,
 * triggers, notify) and leaves nothing behind (a NOTIFY in a rolled-back
 * transaction is never delivered, no worker wakes up).
 * ATTN: only true when the doctrine transports use the app's default
 * connection (doctrine://default), which this check's transaction covers.
 */
final class QueueWriteCheck implements CheckInterface
{
    /**
     * @param ServiceProviderInterface<mixed> $receivers every transport, by name (and by service id)
     */
    public function __construct(
        private Connection $connection,
        private MessageBusInterface $bus,
        #[Autowire(service: 'messenger.receiver_locator')]
        private ServiceProviderInterface $receivers,
    ) {
    }

    public static function getGroup(): string
    {
        return 'database';
    }

    public function run(): array
    {
        $transports = $this->doctrineTransports();

        if ($transports === []) {
            return [];
        }

        $started = false;

        try {
            $this->connection->beginTransaction();
            $started = true;

            $this->bus->dispatch(new TestMessage(), [new TransportNamesStamp($transports)]);
        } catch (Throwable $e) {
            return [new Issue('messages cannot be queued, every dispatch fails and its message is LOST', $e)];
        } finally {
            if ($started) {
                $this->connection->rollBack();
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function doctrineTransports(): array
    {
        $names = [];

        foreach (array_keys($this->receivers->getProvidedServices()) as $name) {
            if (!str_starts_with($name, 'messenger.transport.') && $this->receivers->get($name) instanceof DoctrineTransport) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
