<?php

declare(strict_types=1);

namespace AgentCat\Internal\Id;

use AgentCat\Internal\Handles\SessionIdSource;
use AgentCat\Internal\Support\Js;

/** @internal */
final class SessionId
{
    /** The shape of every session ID this SDK derives. `\z` (not `$`) so a trailing newline does not match. */
    public const string PATTERN = '/\Ases_[0-9A-Za-z]{27}\z/';

    /** Deterministic session id; must match the TypeScript `deriveSessionId` byte for byte. */
    public static function derive(string $id, ?string $projectId): string
    {
        return self::fromHash(($projectId !== null && $projectId !== '') ? $id . ':' . $projectId : $id);
    }

    /**
     * The session ID of a conversation value that an agent sent as `session_id`; must match the TypeScript
     * `deriveConversationSessionId` byte for byte. The same value, project, actor and UTC date always give the same
     * ID, so a stateless server needs no stored state. A conversation that crosses UTC midnight becomes two sessions,
     * and anonymous callers that send the same value on the same day share one.
     *
     * @param string $value the trimmed conversation value
     * @param string|null $actorId the user ID that `identify` resolved for the call; null or '' for none
     * @param \DateTimeInterface $time the event timestamp; its UTC date is part of the hash
     */
    public static function deriveConversation(string $value, ?string $projectId, ?string $actorId, \DateTimeInterface $time): string
    {
        return self::fromHash(self::conversationHashInput($value, $projectId, $actorId, $time));
    }

    /**
     * The `JSON.stringify` text of `["conversation", value, projectId, actorId, "YYYY-MM-DD"]`: no escaped `/` or
     * non-ASCII characters. A JSON array keeps the parts apart, so no value can imitate another part. Invalid UTF-8
     * becomes U+FFFD, as everywhere else in the SDK.
     */
    public static function conversationHashInput(string $value, ?string $projectId, ?string $actorId, \DateTimeInterface $time): string
    {
        $day = \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');

        return json_encode(
            ['conversation', $value, $projectId ?? '', $actorId ?? '', $day],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * A non-empty hook value (trimmed) derives the session; anything else leaves the event without a session ID, and
     * the AgentCat backend assigns the session.
     *
     * @return array{0: string, 1: SessionIdSource}
     */
    public static function fromHookValue(mixed $value, ?string $projectId): array
    {
        if (is_string($value)) {
            $trimmed = Js::trim($value);
            if ($trimmed !== '') {
                return [self::derive($trimmed, $projectId), SessionIdSource::Hook];
            }
        }

        return ['', SessionIdSource::Omitted];
    }

    /** Fixed epoch plus a hash-derived offset (at most one year), and 16 hash bytes as the payload. */
    private static function fromHash(string $input): string
    {
        $hash = hash('sha256', $input, true);
        $u32 = Ksuid::readUint32($hash);
        $timestampMs = 1_704_067_200_000 + ($u32 % 31_536_000_000);

        return 'ses_' . Ksuid::fromParts($timestampMs, substr($hash, 4, 16));
    }
}
