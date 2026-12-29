<?php

namespace Pack\Status\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * State of one cron job: its last run, its last success, and since when it fails. One row per
 * command, overwritten at each run, no history. Read by /_check/crons and the controlroom's
 * Status > Crons (README, "Cron jobs").
 *
 * Mapping only, for the migrations: rows are read and written in SQL by Pack\Status\Cron.
 */
#[ORM\Table(name: 'cron_run')]
#[ORM\Entity]
class CronRun
{
    /** canonical command name, never an alias */
    #[ORM\Id]
    #[ORM\Column(length: 100)]
    public string $command;

    /** row creation: the age of a job that never succeeded counts from here */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $watchedSince;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $lastSuccessAt = null;

    /** first failure since the last success, null when the last run succeeded */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $failingSince = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $lastError = null;
}
