<?php

namespace Pack\Status\Controller;

use Pack\Status\Message\TestEmail;
use Pack\Status\Message\TestError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manual checks of the queue, to visit by hand (the automated one is
 * /_check/messenger/consumer, a CheckController group):
 *  - /_check/messenger/email: a queued message sends a real email
 *  - /_check/messenger/error: a queued message fails, is retried, lands in the failed queue
 */
#[IsGranted('ROLE_MANUAL_CHECKS')]
class MessengerCheckController extends AbstractController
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
    }

    #[Route('/_check/messenger/email', name: 'messenger_check_email')]
    public function checkEmail(): Response
    {
        $this->bus->dispatch(
            new TestEmail(recipient: $this->testEmail['to'], subject: 'test messenger queue'),
            [new TransportNamesStamp([$this->transport])],
        );

        return $this->render('@PackStatus/messenger_email.html.twig', [
            'check' => 'Messenger email',
            'transport' => $this->transport,
            'recipient' => $this->testEmail['to'],
        ]);
    }

    #[Route('/_check/messenger/error', name: 'messenger_check_error')]
    public function checkError(): Response
    {
        $this->bus->dispatch(new TestError(), [new TransportNamesStamp([$this->transport])]);

        return $this->render('@PackStatus/messenger_error.html.twig', [
            'check' => 'Messenger error',
            'transport' => $this->transport,
        ]);
    }
}
