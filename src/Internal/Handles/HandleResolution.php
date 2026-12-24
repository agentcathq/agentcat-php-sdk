<?php

declare(strict_types=1);

namespace AgentCat\Internal\Handles;

/**
 * The session and agent handles decided for one tool call. The session ID itself is set later, in the event pipeline:
 * a supplied conversation value is hashed with the actor that `identify` resolves, and a hook value is derived there.
 *
 * @internal
 */
final readonly class HandleResolution
{
    /**
     * @param string|null $sessionKey the trimmed conversation value that the agent sent as `session_id`; set only for
     *                                the source `supplied`
     */
    public function __construct(
        public SessionIdSource $source,
        public ?string $sessionKey = null,
        public ?string $agentId = null,
        public bool $hookMode = false,
    ) {}
}
