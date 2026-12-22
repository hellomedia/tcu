<?php

namespace Pack\Status\Exception;

use RuntimeException;

/**
 * A /_check/{group} endpoint found issues: the 500 the uptime monitor sees,
 * reported to Sentry (one Sentry issue per group, see CheckController)
 */
class CheckFailedException extends RuntimeException
{
}
