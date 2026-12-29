<?php

namespace Pack\Status\Cron;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Exception\ExceptionInterface as ConsoleInputException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Throwable;

/**
 * Saves the outcome of every run of a watched cron job (`cron_jobs` in pack_status.yaml) for
 * /_check/crons. README, "Cron jobs"
 *
 * A run by hand counts like the cron's, so rerunning a repaired job clears its alert; a run with
 * options or arguments (app:stats:refresh --one) does not, since it is not the job the cron does.
 *
 * A PHP fatal (memory limit) never gets here: the job is then reported by its age, once it has
 * gone too long without a success.
 *
 * Plain SQL, not the entity: a failed command often leaves the entity manager closed.
 */
#[WithMonologChannel('cron')]
final class CronRunRecorder
{
    private const int ERROR_MAX_LENGTH = 1000;

    private ?Throwable $error = null;

    /**
     * @param array<string, int> $cronJobs command => hours allowed without a success
     */
    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'pack_status.cron_jobs')]
        private array $cronJobs,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Dispatched before TERMINATE when the command threw
     */
    #[AsEventListener(event: ConsoleEvents::ERROR)]
    public function onError(ConsoleErrorEvent $event): void
    {
        $this->error = $event->getError();
    }

    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function onTerminate(ConsoleTerminateEvent $event): void
    {
        $error = $this->error;
        $this->error = null;

        $command = $event->getCommand();
        $name = $command?->getName(); // the canonical name, also when run through an alias

        if ($command === null
            || $name === null
            || !isset($this->cronJobs[$name])
            || $error instanceof ConsoleInputException // mistyped option: the job itself did not run
            || $this->hasCustomInput($command, $event->getInput())
        ) {
            return;
        }

        try {
            // left open by a failed command: every query would be refused
            while ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            if ($event->getExitCode() === Command::SUCCESS) {
                $this->saveSuccess($name);
            } else {
                $this->saveFailure($name, $error?->getMessage() ?? 'exit code ' . $event->getExitCode());
            }
        } catch (Throwable $e) {
            // never turn a finished job into a failed one
            $this->logger->error('Cron run not recorded: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    private function saveSuccess(string $command): void
    {
        $this->connection->executeStatement(
            'INSERT INTO cron_run (command, watched_since, last_run_at, last_success_at)
             VALUES (:command, :now, :now, :now)
             ON CONFLICT (command) DO UPDATE
             SET last_run_at = :now, last_success_at = :now, failing_since = NULL, last_error = NULL',
            ['command' => $command, 'now' => new DateTimeImmutable()],
            ['now' => Types::DATETIMETZ_IMMUTABLE],
        );
    }

    private function saveFailure(string $command, string $error): void
    {
        $this->connection->executeStatement(
            'INSERT INTO cron_run AS run (command, watched_since, last_run_at, failing_since, last_error)
             VALUES (:command, :now, :now, :now, :error)
             ON CONFLICT (command) DO UPDATE
             SET last_run_at = :now, failing_since = COALESCE(run.failing_since, :now), last_error = :error',
            [
                'command' => $command,
                'now' => new DateTimeImmutable(),
                'error' => mb_substr(mb_scrub($error), 0, self::ERROR_MAX_LENGTH),
            ],
            ['now' => Types::DATETIMETZ_IMMUTABLE],
        );
    }

    /**
     * Only the command's own options and arguments: --env, -v... change nothing to the job
     */
    private function hasCustomInput(Command $command, InputInterface $input): bool
    {
        $definition = $command->getNativeDefinition();

        foreach ($definition->getOptions() as $option) {
            if ($input->hasOption($option->getName()) && $input->getOption($option->getName()) !== $option->getDefault()) {
                return true;
            }
        }

        foreach ($definition->getArguments() as $argument) {
            if ($input->hasArgument($argument->getName()) && $input->getArgument($argument->getName()) !== $argument->getDefault()) {
                return true;
            }
        }

        return false;
    }
}
