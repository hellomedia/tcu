<?php

namespace Pack\Status\Exception;

use Pack\Status\Check\Issue;
use RuntimeException;

/**
 * A /_check/{group} endpoint found issues: logged and reported to Sentry with every detail (one
 * Sentry issue per group, see CheckController), rendered as a page without them (CheckFailedListener)
 */
class CheckFailedException extends RuntimeException
{
    /**
     * @param non-empty-list<Issue> $issues
     * @param list<string>          $infos  InfoCheckInterface
     */
    public function __construct(
        public readonly string $group,
        public readonly array $issues,
        public readonly array $infos = [],
    ) {
        $messages = array_map(static fn (Issue $issue): string => $issue->getFullMessage(), $issues);
        $causes = array_filter(array_map(static fn (Issue $issue) => $issue->cause, $issues));

        parent::__construct(\sprintf('Check %s: %s', $group, implode(', ', $messages)), previous: array_values($causes)[0] ?? null);
    }
}
