<?php

namespace Pack\Status\Cron;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Which cron jobs are in trouble: last run failed, or no success for too long (`cron_jobs` in
 * pack_status.yaml). README, "Cron jobs"
 *
 * @phpstan-type CronJob array{
 *     command: string, maxAgeHours: int, failing: bool, since: ?DateTimeImmutable,
 *     lastRunAt: ?DateTimeImmutable, lastSuccessAt: ?DateTimeImmutable, lastError: ?string
 * }
 */
final class CronHealthChecker
{
    private const string TIMEZONE = 'Europe/Brussels';
    private const string NIGHT_START = '22:00';
    private const string NIGHT_END = '08:00';

    /**
     * @param array<string, int> $cronJobs command => hours allowed without a success
     */
    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'pack_status.cron_jobs')]
        private array $cronJobs,
    ) {
    }

    /**
     * Every watched job with its state. "since": when it became an issue, i.e. its first failure,
     * or the moment its last success got too old; null when it is fine.
     *
     * @return list<CronJob>
     */
    public function getJobs(): array
    {
        $now = new DateTimeImmutable();
        $rows = $this->fetchRows($now);
        $jobs = [];

        foreach ($this->cronJobs as $command => $maxAgeHours) {
            $row = $rows[$command];
            $lastSuccessAt = self::toDate($row['last_success_at']);
            $failingSince = self::toDate($row['failing_since']);
            $lateAt = ($lastSuccessAt ?? new DateTimeImmutable((string) $row['watched_since']))->modify("+{$maxAgeHours} hours");

            $jobs[] = [
                'command' => $command,
                'maxAgeHours' => $maxAgeHours,
                'failing' => $failingSince !== null,
                'since' => $failingSince ?? ($lateAt < $now ? $lateAt : null),
                'lastRunAt' => self::toDate($row['last_run_at']),
                'lastSuccessAt' => $lastSuccessAt,
                'lastError' => $row['last_error'],
            ];
        }

        return $jobs;
    }

    /**
     * @return list<CronJob> the jobs of getJobs() that failed or are late
     */
    public function findIssues(): array
    {
        return array_values(array_filter($this->getJobs(), static fn (array $job) => $job['since'] !== null));
    }

    /**
     * True for an issue that appeared during the current night: it can wait for the morning. One
     * already reported before the night is not held, the monitor would announce a recovery at 22:00
     * and a new failure at 08:00.
     */
    public function isHeldUntilMorning(DateTimeImmutable $since, DateTimeImmutable $now = new DateTimeImmutable()): bool
    {
        $now = $now->setTimezone(new DateTimeZone(self::TIMEZONE));

        if ($now >= $now->modify(self::NIGHT_START)) {
            $nightStart = $now->modify(self::NIGHT_START);
        } elseif ($now < $now->modify(self::NIGHT_END)) {
            $nightStart = $now->modify('yesterday ' . self::NIGHT_START);
        } else {
            return false;
        }

        return $since >= $nightStart;
    }

    /**
     * @return array<string, array<string, ?string>> by command, at least one per watched job
     */
    private function fetchRows(DateTimeImmutable $now): array
    {
        $rows = $this->fetchExistingRows();
        $missing = array_diff_key($this->cronJobs, $rows);

        if ($missing === []) {
            return $rows;
        }

        // a job seen for the first time (first deploy, new crontab line) is given one full
        // interval to run before it counts as late
        foreach (array_keys($missing) as $command) {
            $this->connection->executeStatement(
                'INSERT INTO cron_run (command, watched_since) VALUES (:command, :now) ON CONFLICT (command) DO NOTHING',
                ['command' => $command, 'now' => $now],
                ['now' => Types::DATETIMETZ_IMMUTABLE],
            );
        }

        return $this->fetchExistingRows();
    }

    /**
     * @return array<string, array<string, ?string>>
     */
    private function fetchExistingRows(): array
    {
        return $this->connection->fetchAllAssociativeIndexed(
            'SELECT command, watched_since, last_run_at, last_success_at, failing_since, last_error FROM cron_run',
        );
    }

    private static function toDate(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value);
    }
}
