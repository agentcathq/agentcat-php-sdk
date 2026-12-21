<?php

declare(strict_types=1);

namespace AgentCat\Internal\Handles;

use AgentCat\Internal\Constants;
use AgentCat\Internal\Support\Js;

/** @internal */
final class HandleResolver
{
    /**
     * @param mixed $arguments the decoded `params.arguments`
     */
    public static function resolve(
        mixed $arguments,
        bool $hookMode,
        bool $enableAgentTracking,
        bool $sessionParamIsOurs,
    ): HandleResolution {
        $sessionKey = null;
        if ($hookMode) {
            // Provisional: the hook runs in the event pipeline, which sets the session and the final source.
            $source = SessionIdSource::Hook;
        } elseif (!$sessionParamIsOurs) {
            // The tool declares its own session_id: nothing in the arguments is ours to read.
            $source = SessionIdSource::Foreign;
        } else {
            $supplied = self::conversationValue($arguments);
            if ($supplied !== null && strtolower($supplied) !== Constants::SESSION_START_SENTINEL) {
                // Any value is a conversation value: it is hashed, never adopted, so no shape is required of it.
                $sessionKey = $supplied;
                $source = SessionIdSource::Supplied;
            } else {
                // Absent, empty, or the start word of the earlier handshake: the backend assigns the session.
                $source = SessionIdSource::Omitted;
            }
        }

        $agentId = $enableAgentTracking ? self::extractHandle($arguments, Constants::PARAM_AGENT_ID) : null;

        return new HandleResolution($source, $sessionKey, $agentId, $hookMode);
    }

    /**
     * The conversation value of the `session_id` argument, trimmed. The schema asks for a string, but agents send a
     * Unix timestamp as a number often enough that a finite number counts too, in its JavaScript decimal form.
     */
    public static function conversationValue(mixed $arguments): ?string
    {
        if (!$arguments instanceof \stdClass || !property_exists($arguments, Constants::PARAM_SESSION_ID)) {
            return null;
        }
        $value = $arguments->{Constants::PARAM_SESSION_ID};
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return Js::string($value);
        }

        return self::extractHandle($arguments, Constants::PARAM_SESSION_ID);
    }

    private static function extractHandle(mixed $arguments, string $name): ?string
    {
        if (!$arguments instanceof \stdClass || !property_exists($arguments, $name)) {
            return null;
        }
        $value = $arguments->{$name};
        if (!is_string($value)) {
            return null;
        }
        $trimmed = Js::trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
