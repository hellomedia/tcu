<?php

namespace Pack\Status\Command;

use Pack\Status\Message\TestEmail;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

#[AsCommand(
    name: 'pack:status:test-email',
    description: 'Send a test email through the queue (pack_status.test_email recipient)',
)]
class SendTestEmailCommand extends Command
{
    /**
     * @param array{from: string, to: string, template: ?string} $testEmail
     */
    public function __construct(
        private MessageBusInterface $bus,
        #[Autowire(param: 'pack_status.messenger_transport')]
        private string $transport,
        #[Autowire(param: 'pack_status.test_email')]
        private array $testEmail,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->bus->dispatch(
            new TestEmail(recipient: $this->testEmail['to'], subject: 'test messenger queue'),
            [new TransportNamesStamp([$this->transport])],
        );

        (new SymfonyStyle($input, $output))->success("Message sent to the {$this->transport} queue, email to {$this->testEmail['to']}");

        return Command::SUCCESS;
    }
}
