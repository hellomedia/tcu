<?php

namespace App\Service;

use App\Entity\User;
use Sentry\Event;
use Sentry\UserDataBag;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Sentry before_send callback (sentry.yaml).
 * With send_default_pii, the bundle sends User::getUserIdentifier() as the user id, so the email:
 * replace it with the id of the user, or the IP address of an anonymous visitor (helps to spot bots).
 * https://docs.sentry.io/platforms/php/guides/symfony/data-management/sensitive-data/#scrubbing-data
 */
class Sentry
{
    public function __construct(
        private Security $security,
        private RequestStack $requestStack,
    ) {
    }

    public function __invoke(Event $event): Event
    {
        $request = $this->requestStack->getCurrentRequest();

        // No request in the queue worker and in commands
        if (!$request) {
            return $event;
        }

        $user = $this->security->getUser();
        $userData = new UserDataBag();

        if ($user instanceof User) {
            $userData->setId($user->getId());
        } else {
            $userData->setIpAddress($request->getClientIp());
        }

        $event->setUser($userData);

        return $event;
    }
}
