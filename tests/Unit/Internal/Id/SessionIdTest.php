<?php

declare(strict_types=1);

namespace AgentCat\Tests\Unit\Internal\Id;

use AgentCat\Internal\Handles\SessionIdSource;
use AgentCat\Internal\Id\SessionId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('ac-04-7')]
#[Group('ac-04-8')]
final class SessionIdTest extends TestCase
{
    public function testDerivedIdsMatchThePattern(): void
    {
        $at = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        $this->assertMatchesRegularExpression(SessionId::PATTERN, SessionId::derive('anything', 'proj_1'));
        $this->assertMatchesRegularExpression(SessionId::PATTERN, SessionId::deriveConversation('fix-login-bug', 'proj_1', 'user-1', $at));
        $this->assertMatchesRegularExpression(SessionId::PATTERN, SessionId::deriveConversation('', null, null, $at));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonMatching(): iterable
    {
        yield 'task id' => ['task_2xF9kQm3rTvB8nLpYw7ZcHd4Ke'];
        yield 'no prefix' => ['2xF9kQm3rTvB8nLpYw7ZcHd4Ke1'];
        yield 'short' => ['ses_abc'];
        yield 'too long' => ['ses_' . str_repeat('a', 28)];
        yield 'empty' => [''];
        yield 'dashes' => ['ses_' . str_repeat('-', 27)];
        yield 'trailing newline' => ['ses_' . str_repeat('a', 27) . "\n"];
    }

    #[DataProvider('nonMatching')]
    public function testPatternRejects(string $value): void
    {
        $this->assertDoesNotMatchRegularExpression(SessionId::PATTERN, $value);
    }

    public function testFromHookValueDerivesFromTrimmedString(): void
    {
        $this->assertSame(
            ['ses_2afjLT0irA6g3tOA5CklOPgcSqQ', SessionIdSource::Hook],
            SessionId::fromHookValue('  corr-1  ', 'proj_1'),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unusableHookValues(): iterable
    {
        yield 'null' => [null];
        yield 'blank' => ['   '];
        yield 'int' => [42];
        yield 'array' => [['x']];
    }

    #[Group('ac-04-5')]
    #[Group('ac-04-55')]
    #[DataProvider('unusableHookValues')]
    public function testFromHookValueGivesNoSessionForUnusableValues(mixed $value): void
    {
        $this->assertSame(['', SessionIdSource::Omitted], SessionId::fromHookValue($value, 'proj_1'));
    }

    public function testDeriveTreatsEmptyProjectLikeNull(): void
    {
        $this->assertSame(SessionId::derive('x', null), SessionId::derive('x', ''));
        $this->assertNotSame(SessionId::derive('x', null), SessionId::derive('x', 'p'));
    }

    #[Group('ac-04-50')]
    public function testEachPartChangesTheConversationId(): void
    {
        $at = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        $base = SessionId::deriveConversation('v', 'p', 'a', $at);

        $this->assertSame($base, SessionId::deriveConversation('v', 'p', 'a', new \DateTimeImmutable('2026-12-21T23:59:59Z')));
        $this->assertNotSame($base, SessionId::deriveConversation('w', 'p', 'a', $at));
        $this->assertNotSame($base, SessionId::deriveConversation('v', 'q', 'a', $at));
        $this->assertNotSame($base, SessionId::deriveConversation('v', 'p', 'b', $at));
        $this->assertNotSame($base, SessionId::deriveConversation('v', 'p', 'a', new \DateTimeImmutable('2026-12-22T00:00:00Z')));
        // A JSON array keeps the parts apart: no value imitates a project.
        $this->assertNotSame(SessionId::deriveConversation('a","b', null, null, $at), SessionId::deriveConversation('a', 'b', null, $at));
    }

    #[Group('ac-04-50')]
    public function testInvalidUtf8IsHashedAsTheReplacementCharacter(): void
    {
        $at = new \DateTimeImmutable('2026-12-21T12:00:00Z');

        $this->assertSame(SessionId::deriveConversation("a\u{FFFD}b", null, null, $at), SessionId::deriveConversation("a\xFFb", null, null, $at));
    }
}
