<?php

namespace Pack\Status\Check\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\Issue;
use Throwable;

/**
 * PostGIS works, in databases where the extension is installed (detected:
 * nothing to configure, a project without PostGIS skips it)
 *
 * The extension stays declared in the database while its library can be
 * gone from the server ("could not access file $libdir/postgis-3"), so
 * build a geography and measure a distance, which loads the library like
 * the app's queries do.
 * Seen 2026-11-28 on kotmarket: a pkg upgrade on the host removed PostGIS,
 * every query touching an address (listing form, distance search) failed.
 */
final class PostgisCheck implements CheckInterface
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
        if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return [];
        }

        try {
            $installed = $this->connection->fetchOne("SELECT 1 FROM pg_extension WHERE extname = 'postgis'");

            if ($installed === false) {
                return [];
            }

            $this->connection->fetchOne(
                "SELECT ST_Distance('SRID=4326;POINT(4.35 50.85)'::geography, 'SRID=4326;POINT(4.70 50.88)'::geography)"
            );
        } catch (Throwable $e) {
            return [new Issue('PostGIS does not work, every geography query fails', $e)];
        }

        return [];
    }
}
