<?php

namespace Pack\Status\Check\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\Issue;
use Throwable;

/**
 * Connections in use against the server's limit (minus the slots kept for
 * superusers): php-fpm opens one per request, the workers and the crons one
 * each, and past the limit every new request fails. PostgreSQL only.
 */
final class ConnectionUsageCheck implements CheckInterface
{
    /** share of the server's connection slots in use above which we alert, before php-fpm gets refused */
    private const MAX_USAGE = 0.8;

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
        if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return [];
        }

        try {
            $row = $this->connection->fetchAssociative(
                "SELECT
                    (SELECT COUNT(*) FROM pg_stat_activity WHERE backend_type = 'client backend') AS used,
                    current_setting('max_connections')::int - current_setting('superuser_reserved_connections')::int AS available"
            );
        } catch (Throwable $e) {
            return [new Issue('cannot read the connection count', $e)];
        }

        if ($row !== false && $row['used'] > self::MAX_USAGE * $row['available']) {
            return ["{$row['used']} connections in use of {$row['available']} available"];
        }

        return [];
    }
}
