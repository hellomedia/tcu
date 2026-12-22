<?php

namespace Pack\Status\Message;

/**
 * Fails in its handler on purpose: see MessengerCheckController::checkError().
 * Dispatched with a TransportNamesStamp (pack_status.messenger_transport), so it needs no routing.
 */
final class TestError
{
}
