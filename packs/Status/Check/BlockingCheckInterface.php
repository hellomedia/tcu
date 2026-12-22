<?php

namespace Pack\Status\Check;

/**
 * A check the rest of its group depends on (e.g. the database connection):
 * when it finds an issue, the group's remaining checks are skipped, so the
 * report names the cause instead of repeating it once per check.
 * Give it a high tag priority so it runs first.
 */
interface BlockingCheckInterface extends CheckInterface
{
}
