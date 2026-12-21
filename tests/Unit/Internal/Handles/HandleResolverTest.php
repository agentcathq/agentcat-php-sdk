<?php

declare(strict_types=1);

namespace AgentCat\Tests\Unit\Internal\Handles;

use AgentCat\Internal\Handles\HandleResolver;
use AgentCat\Internal\Handles\SessionIdSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class HandleResolverTest extends TestCase
{
    private const string VALID = 'ses_abcdefghijklmnopqrstuvwxyz0';

    /** @param array<string, mixed> $props */
    private function args(array $props): \stdClass
    {
        return (object) $props;
    }

    /** @return iterable<string, array{mixed}> */
    public static function omittedSessionValues(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'bool' => [true];
        yield 'object' => [new \stdClass()];
        yield 'list' => [['x']];
        yield 'null' => [null];
        yield 'NAN' => [NAN];
        yield 'INF' => [INF];
    }

    #[Group('ac-04-9')]
    public function testOmittedSessionIdHasNoSession(): void
    {
        $r = HandleResolver::resolve($this->args(['text' => 'x']), false, false, true);
        $this->assertSame(SessionIdSource::Omitted, $r->source);
        $this->assertNull($r->sessionKey);
        $this->assertNull($r->agentId);
        $this->assertFalse($r->hookMode);
    }

    #[Group('ac-04-9')]
    #[DataProvider('omittedSessionValues')]
    public function testNonUsableSessionIdIsOmitted(mixed $value): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => $value]), false, false, true);
        $this->assertSame(SessionIdSource::Omitted, $r->source);
        $this->assertNull($r->sessionKey);
    }

    /** @return iterable<string, array{string}> */
    public static function startValues(): iterable
    {
        foreach (['start', 'START', 'Start', 'sTaRt', '  start  ', " START\t"] as $v) {
            yield bin2hex($v) => [$v];
        }
    }

    #[Group('ac-04-10')]
    #[DataProvider('startValues')]
    public function testStartWordIsOmitted(string $value): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => $value]), false, false, true);
        $this->assertSame(SessionIdSource::Omitted, $r->source);
        $this->assertNull($r->sessionKey);
    }

    /** @return iterable<string, array{string}> */
    public static function conversationValues(): iterable
    {
        foreach (['restart', 'start now', 'starts', 'fix-login-bug', 'ses_abc', self::VALID, 'x'] as $v) {
            yield $v => [$v];
        }
    }

    #[Group('ac-04-11')]
    #[DataProvider('conversationValues')]
    public function testAnyOtherStringIsAConversationValue(string $value): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => $value]), false, false, true);
        $this->assertSame(SessionIdSource::Supplied, $r->source);
        $this->assertSame($value, $r->sessionKey);
    }

    /** @return iterable<string, array{int|float, string}> */
    public static function numbers(): iterable
    {
        yield 'unix seconds' => [1_766_361_600, '1766361600'];
        yield 'zero' => [0, '0'];
        yield 'negative' => [-5, '-5'];
        yield 'float' => [1.5, '1.5'];
        yield 'whole float' => [1766361600.0, '1766361600'];
        yield 'exponent' => [1e21, '1e+21'];
    }

    #[Group('ac-04-11')]
    #[DataProvider('numbers')]
    public function testAFiniteNumberCountsInItsJavaScriptForm(int|float $value, string $expected): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => $value]), false, false, true);
        $this->assertSame(SessionIdSource::Supplied, $r->source);
        $this->assertSame($expected, $r->sessionKey);
    }

    #[Group('ac-04-12')]
    public function testSuppliedValueIsTrimmed(): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => " fix-login-bug\n "]), false, false, true);
        $this->assertSame(SessionIdSource::Supplied, $r->source);
        $this->assertSame('fix-login-bug', $r->sessionKey);
    }

    /** @return iterable<string, array{\stdClass}> */
    public static function foreignArgs(): iterable
    {
        yield 'start' => [(object) ['session_id' => 'start']];
        yield 'valid' => [(object) ['session_id' => self::VALID]];
        yield 'none' => [new \stdClass()];
    }

    #[Group('ac-04-13')]
    #[DataProvider('foreignArgs')]
    public function testForeignWhenParamIsNotOurs(\stdClass $args): void
    {
        $r = HandleResolver::resolve($args, false, false, false);
        $this->assertSame(SessionIdSource::Foreign, $r->source);
        $this->assertNull($r->sessionKey);
    }

    #[Group('ac-04-14')]
    public function testHookModeDoesNotReadArguments(): void
    {
        $r = HandleResolver::resolve($this->args(['session_id' => self::VALID]), true, false, true);
        $this->assertSame(SessionIdSource::Hook, $r->source);
        $this->assertNull($r->sessionKey);
        $this->assertTrue($r->hookMode);
    }

    #[Group('ac-04-14')]
    public function testHookModeWinsOverForeign(): void
    {
        $r = HandleResolver::resolve(new \stdClass(), true, false, false);
        $this->assertSame(SessionIdSource::Hook, $r->source);
    }

    #[Group('ac-04-15')]
    public function testAgentIdIgnoredWhenTrackingOff(): void
    {
        $r = HandleResolver::resolve($this->args(['agent_id' => 'opus']), false, false, true);
        $this->assertNull($r->agentId);
    }

    #[Group('ac-04-15')]
    public function testAgentIdTrimmedWhenTrackingOn(): void
    {
        $r = HandleResolver::resolve($this->args(['agent_id' => ' opus|cc|x ']), false, true, true);
        $this->assertSame('opus|cc|x', $r->agentId);
    }

    #[Group('ac-04-15')]
    public function testAgentIdReadEvenInHookAndForeignModes(): void
    {
        $this->assertSame('a', HandleResolver::resolve($this->args(['agent_id' => 'a']), true, true, true)->agentId);
        $this->assertSame('a', HandleResolver::resolve($this->args(['agent_id' => 'a']), false, true, false)->agentId);
    }

    /** @return iterable<string, array{mixed}> */
    public static function badAgentValues(): iterable
    {
        yield 'omitted' => [new \stdClass()];
        yield 'int' => [(object) ['agent_id' => 5]];
        yield 'object' => [(object) ['agent_id' => new \stdClass()]];
        yield 'blank' => [(object) ['agent_id' => ' ']];
    }

    #[Group('ac-04-15')]
    #[DataProvider('badAgentValues')]
    public function testAgentIdNullWhenOmittedOrNotAString(mixed $args): void
    {
        $this->assertNull(HandleResolver::resolve($args, false, true, true)->agentId);
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonObjects(): iterable
    {
        yield 'null' => [null];
        yield 'list' => [['session_id' => 'x']];
        yield 'string' => ['session_id'];
    }

    #[DataProvider('nonObjects')]
    public function testNonObjectArgumentsHaveNoHandles(mixed $args): void
    {
        $r = HandleResolver::resolve($args, false, true, true);
        $this->assertSame(SessionIdSource::Omitted, $r->source);
        $this->assertNull($r->agentId);
    }
}
