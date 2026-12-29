<?php

namespace Pack\Status\Check;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One check of a /_check/{group} endpoint
 *
 * Every class implementing it is a check (autoconfigured tag), wherever it
 * lives: the pack's generic checks in Pack\Status\Check, a project's own ones
 * in its src/ (e.g. App\Check\...). CheckController runs every check of the
 * requested group, in tag priority order (#[AsTaggedItem(priority: ...)],
 * higher first), and answers 500 listing every issue found.
 */
#[AutoconfigureTag(self::TAG)]
interface CheckInterface
{
    public const TAG = 'pack_status.check';

    /**
     * The endpoint this check belongs to: 'php' => /_check/php
     * (CheckController lists the routes of the pack's groups)
     */
    public static function getGroup(): string;

    /**
     * @return list<string|Issue> the issues found, empty when everything works. They show on a public page:
     *                            an Issue keeps the details (exception message, server path...) out of it
     */
    public function run(): array;
}
