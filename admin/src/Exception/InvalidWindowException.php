<?php

namespace Admin\Exception;

use InvalidArgumentException;

/**
 * Thrown if time window is not a multiple of slot duration
 */
class InvalidWindowException extends InvalidArgumentException
{
}
