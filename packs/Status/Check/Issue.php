<?php

namespace Pack\Status\Check;

use Throwable;

/**
 * An issue with something to hide: the /_check/* pages are public, so $message only holds a text we
 * wrote. $detail and the message of $cause (database host, SQL, server paths) go to the logs and Sentry only.
 *
 * A check with nothing to hide returns a plain string instead.
 */
final readonly class Issue
{
    public function __construct(
        public string $message,
        public ?Throwable $cause = null,
        private ?string $detail = null,
    ) {
    }

    public function getFullMessage(): string
    {
        $detail = $this->detail ?? $this->cause?->getMessage();

        return $detail === null ? $this->message : "{$this->message} ({$detail})";
    }
}
