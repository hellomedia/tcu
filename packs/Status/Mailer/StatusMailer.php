<?php

namespace Pack\Status\Mailer;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

class StatusMailer
{
    /**
     * @param array{from: string, to: string, template: ?string} $testEmail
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
            ->context(['content' => $subject])
        ;

        // the project's template (its layout gets tested too), or the pack's plain text
        if ($this->testEmail['template'] !== null) {
            $email->htmlTemplate($this->testEmail['template']);
        } else {
            $email->textTemplate('@PackStatus/email/test_email.txt.twig');
        }

        $this->mailer->send($email);
    }
}
