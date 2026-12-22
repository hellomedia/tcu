<?php

namespace Pack\Status\Mailer;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

class StatusMailer
{
    /**
     * @param array{from: string, to: string} $testEmail
     */
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(param: 'pack_status.test_email')]
        private array $testEmail,
    ) {
    }

    public function sendTestEmail(string $recipient, string $subject): void
    {
        $email = (new TemplatedEmail())
            ->from($this->testEmail['from'])
            ->to($recipient)
            ->subject($subject)
            ->textTemplate('@PackStatus/email/test_email.txt.twig')
            ->context(['content' => $subject])
        ;

        $this->mailer->send($email);
    }
}
