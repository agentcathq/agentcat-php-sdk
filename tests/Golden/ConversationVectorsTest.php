<?php

declare(strict_types=1);

namespace AgentCat\Tests\Golden;

use AgentCat\Internal\Id\SessionId;
use AgentCat\Tests\Support\Golden;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** The session ID derived from a conversation value: the vectors of the TypeScript SDK (2.3.0-beta.7). */
#[Group('ac-04-50')]
final class ConversationVectorsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, ?string, string, string, string}>
     */
    public static function vectors(): iterable
    {
        $rows = Golden::json('handles/conversation-vectors.json');
        self::assertIsArray($rows);
        $number = 0;
        foreach ($rows as $row) {
            ++$number;
            self::assertInstanceOf(\stdClass::class, $row);
            self::assertIsString($row->value);
            self::assertTrue($row->projectId === null || is_string($row->projectId));
            self::assertTrue($row->actorId === null || is_string($row->actorId));
            self::assertIsString($row->time);
            self::assertIsString($row->hashInput);
            self::assertIsString($row->sessionId);
            yield 'json #' . $number => [$row->value, $row->projectId, $row->actorId, $row->time, $row->hashInput, $row->sessionId];
        }
    }

    #[DataProvider('vectors')]
    public function testDerivationMatchesTypeScript(string $value, ?string $projectId, ?string $actorId, string $time, string $hashInput, string $expected): void
    {
        $at = new \DateTimeImmutable($time);

        $this->assertSame($hashInput, SessionId::conversationHashInput($value, $projectId, $actorId, $at));
        $this->assertSame($expected, SessionId::deriveConversation($value, $projectId, $actorId, $at));
    }

    /**
     * The cross-SDK conversation vectors, written out, so a change of the JSON file cannot hide a change of the vectors.
     *
     * @return iterable<string, array{string, ?string, ?string, string, string}>
     */
    public static function writtenOutVectors(): iterable
    {
        $late = '2026-12-21T23:59:59.999Z';
        yield '1' => ['fix-login-bug', 'proj_abc', 'user-1', $late, 'ses_2c4WrzCvn46X8P0oaqtxlQzqn5b'];
        yield '2' => ['fix-login-bug', 'proj_abc', null, $late, 'ses_2bukOKpFdv94B4gdzXGEsl6mWBL'];
        yield '3' => ['fix-login-bug', null, null, $late, 'ses_2bTpVmIFpy1xoPHmjaKvUicFz9r'];
        yield '4' => ['fix-login-bug', 'proj_abc', 'user-1', '2026-12-22T00:00:00.000Z', 'ses_2bgM3puT2VJNeg5e65Dca6l0l6z'];
        yield '5' => ['1766361600', 'proj_abc', 'user-1', $late, 'ses_2ausTvp11ZY1BWxzrbUWSKDW5BC'];
        yield '6' => ["café \"quoted\" \\ back\ttab", 'proj_abc', '用户', $late, 'ses_2aWjT7FG4f96zyKq2CkavPGxaW5'];
        yield '7' => ['emoji-😀-slug', 'proj_abc', 'a/b<c>&d', $late, 'ses_2cHZgLgHCOteN2Ix0DiV5VX5Hb0'];
    }

    #[DataProvider('writtenOutVectors')]
    public function testTheWrittenOutVectors(string $value, ?string $projectId, ?string $actorId, string $time, string $expected): void
    {
        $this->assertSame($expected, SessionId::deriveConversation($value, $projectId, $actorId, new \DateTimeImmutable($time)));
    }

    public function testHashInputEscapesLikeJavaScript(): void
    {
        $at = new \DateTimeImmutable('2026-12-21T23:59:59.999Z');

        $this->assertSame(
            '["conversation","café \"quoted\" \\\\ back\ttab","proj_abc","用户","2026-12-21"]',
            SessionId::conversationHashInput("café \"quoted\" \\ back\ttab", 'proj_abc', '用户', $at),
        );
        $this->assertSame(
            '["conversation","emoji-😀-slug","proj_abc","a/b<c>&d","2026-12-21"]',
            SessionId::conversationHashInput('emoji-😀-slug', 'proj_abc', 'a/b<c>&d', $at),
        );
    }

    public function testDateIsTheUtcDateOfTheEventTime(): void
    {
        // 23:30 in New York on Dec 21 is Dec 22 in UTC.
        $at = new \DateTimeImmutable('2026-12-21T23:30:00-05:00');

        $this->assertStringEndsWith(',"2026-12-22"]', SessionId::conversationHashInput('x', null, null, $at));
    }

    public function testEmptyProjectAndActorCountAsNone(): void
    {
        $at = new \DateTimeImmutable('2026-12-21T23:59:59.999Z');

        $this->assertSame(
            SessionId::deriveConversation('fix-login-bug', null, null, $at),
            SessionId::deriveConversation('fix-login-bug', '', '', $at),
        );
    }

    #[Group('ac-04-6')]
    public function testHookDerivationIsUnchanged(): void
    {
        $this->assertSame('ses_2c919YHjbR7vTermr7VDVlJRtAM', SessionId::derive('customer-session-42', 'proj_abc'));
    }
}
