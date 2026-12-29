<?php

namespace Pack\Status\Check\Database;

use Doctrine\DBAL\Connection;
use Pack\Status\Check\BlockingCheckInterface;
use Pack\Status\Check\Issue;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Throwable;

/**
 * Nothing else in the database group can work without a connection: runs
 * first, and stops the group when it fails
 */
#[AsTaggedItem(priority: 100)]
final class DatabaseConnectionCheck implements BlockingCheckInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function getGroup(): string
    {
        return 'database';
    }

    public function run(): array
    {
        try {
            $this->connection->fetchOne('SELECT 1');
        } catch (Throwable $e) {
            return [new Issue('cannot query the database', $e)];
        }

        return [];
    }
}
