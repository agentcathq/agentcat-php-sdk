<?php

declare(strict_types=1);

namespace AgentCat\Internal\Handles;

/**
 * Where a session id came from. The SDK never creates a random session ID: `omitted` leaves the event without one.
 *
 * @internal
 */
enum SessionIdSource: string
{
    case Supplied = 'supplied';
    case Omitted = 'omitted';
    case Foreign = 'foreign';
    case Hook = 'hook';
}
