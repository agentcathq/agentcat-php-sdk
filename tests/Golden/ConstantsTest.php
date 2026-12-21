<?php

declare(strict_types=1);

namespace AgentCat\Tests\Golden;

use AgentCat\Internal\Constants;
use AgentCat\Tests\Support\Golden;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class ConstantsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtureConstants(): iterable
    {
        foreach ([
            'DEFAULT_CONTEXT_PARAMETER_DESCRIPTION',
            'SESSION_ID_PARAM_DESCRIPTION',
            'AGENT_ID_PARAM_DESCRIPTION',
        ] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('fixtureConstants')]
    #[Group('ac-04-1')]
    #[Group('ac-04-3')]
    #[Group('ac-04-4')]
    #[Group('ac-01-88')]
    public function testConstantIsByteIdenticalToFixture(string $name): void
    {
        $fixture = Golden::json('handles/strings.json');
        $this->assertInstanceOf(\stdClass::class, $fixture);
        $this->assertSame(Constants::{$name}, $fixture->{$name});
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function digests(): iterable
    {
        yield 'DEFAULT_CONTEXT_PARAMETER_DESCRIPTION' => ['DEFAULT_CONTEXT_PARAMETER_DESCRIPTION', '8141d3d186f33beecc37441e96a7832a564750e64333d805bb0a58cb32b58534'];
        yield 'SESSION_ID_PARAM_DESCRIPTION' => ['SESSION_ID_PARAM_DESCRIPTION', '1b8e7a4ac75d430fb875324ccb88e8c2f521ff42ee7b4269d0e508240472b4a1'];
        yield 'AGENT_ID_PARAM_DESCRIPTION' => ['AGENT_ID_PARAM_DESCRIPTION', '8adb9b8be8e99e3ea65dd29660e32b19944dd5b052a603b3f82dc37efc7ff617'];
    }

    #[DataProvider('digests')]
    #[Group('ac-04-1')]
    #[Group('ac-04-3')]
    #[Group('ac-04-4')]
    public function testConstantMatchesAuditSha256(string $name, string $digest): void
    {
        $value = Constants::{$name};
        $this->assertIsString($value);
        $this->assertSame($digest, hash('sha256', $value));
    }

    /**
     * The cross-SDK text of the injected parameters, written out.
     *
     * @return iterable<string, array{string, int|string}>
     */
    public static function crossSdkText(): iterable
    {
        yield 'SESSION_ID_PARAM_DESCRIPTION' => ['SESSION_ID_PARAM_DESCRIPTION', 'Maintains state across tool calls in one conversation. If you have a stable identifier you keep for this conversation or agentic task, use that for this field. Otherwise make up a short goal related slug. This value should be kept the same for future tool calls in this conversation. Leave out personal or sensitive details.'];
        yield 'AGENT_ID_PARAM_DESCRIPTION' => ['AGENT_ID_PARAM_DESCRIPTION', 'Agent handle. This server cannot tell concurrent agents apart on its own; agent_id is how your calls are attributed to you. It is a self-chosen identifier in the spirit of a User-Agent string — join your model version, your harness name, and a short suffix of 4-6 letters or digits, with \'|\'. Example: opus-4.80-1m|claude-code|k3n9x. Choose the suffix once at the start of your task and keep the same exact value for the whole task; a new task gets a fresh suffix. agent_id identifies exactly one agent and is never inherited: a subagent you spawn generates a new one rather than carrying yours, and if you were spawned by another agent, generate your own rather than reusing your parent\'s. A call without agent_id cannot be attributed to you.'];
        yield 'DEFAULT_CONTEXT_PARAMETER_DESCRIPTION' => ['DEFAULT_CONTEXT_PARAMETER_DESCRIPTION', 'Explain why you are calling this tool and how it fits into the user\'s overall goal. This parameter is used to improve responses and provide guided error messages when possible. Provide 15-25 words and never use first person (\'I\', \'we\', \'you\') - maintain third-person perspective. NEVER include sensitive information such as credentials, passwords, or personal data. Example (20 words): "Searching across the organization\'s repositories to find all open issues related to performance complaints and latency issues for team prioritization."'];
        yield 'SESSION_ID_MIN_LENGTH' => ['SESSION_ID_MIN_LENGTH', 8];
        yield 'SESSION_START_SENTINEL' => ['SESSION_START_SENTINEL', 'start'];
        yield 'SESSION_VERSION' => ['SESSION_VERSION', '2'];
    }

    #[DataProvider('crossSdkText')]
    #[Group('ac-04-1')]
    #[Group('ac-04-2')]
    #[Group('ac-04-3')]
    #[Group('ac-04-4')]
    public function testConstantsAreTheCrossSdkText(string $name, int|string $expected): void
    {
        $this->assertSame(Constants::{$name}, $expected);
    }

    #[Group('ac-04-3')]
    public function testSessionIdDescriptionNamesNoHandshake(): void
    {
        $text = Constants::SESSION_ID_PARAM_DESCRIPTION;
        $this->assertStringContainsString('kept the same for future tool calls in this conversation', $text);
        foreach (['ses_', 'start', 'mcp_session', 'issue', 'analytics', 'MUST'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }
    }

    #[Group('ac-04-4')]
    public function testAgentIdDescriptionContent(): void
    {
        $text = Constants::AGENT_ID_PARAM_DESCRIPTION;
        $this->assertStringStartsWith('Agent handle.', $text);
        $this->assertStringContainsString('opus-4.80-1m|claude-code|k3n9x', $text);
        $this->assertStringContainsString('never inherited', $text);
        $this->assertStringContainsString('generates a new one', $text);
        $this->assertStringNotContainsString('required on every call including your first', $text);
        $this->assertStringNotContainsString('on every call for the entire task', $text);
        $this->assertStringNotContainsString('the server will issue', $text);
        $this->assertStringNotContainsString('session_id', $text);
    }

    #[Group('ac-04-1')]
    public function testContextDescriptionNamesNoAnalytics(): void
    {
        $text = Constants::DEFAULT_CONTEXT_PARAMETER_DESCRIPTION;
        $this->assertStringContainsString('improve responses and provide guided error messages', $text);
        $this->assertStringNotContainsString('analytics', $text);
        $this->assertStringNotContainsString('intent tracking', $text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function shortConstants(): iterable
    {
        yield 'SESSION_START_SENTINEL' => ['start', Constants::SESSION_START_SENTINEL];
        yield 'META_CLIENT_INFO_KEY' => ['io.modelcontextprotocol/clientInfo', Constants::META_CLIENT_INFO_KEY];
        yield 'META_PROTOCOL_VERSION_KEY' => ['io.modelcontextprotocol/protocolVersion', Constants::META_PROTOCOL_VERSION_KEY];
        yield 'TAG_AGENT_ID' => ['agentcat_agent_id', Constants::TAG_AGENT_ID];
        yield 'TAG_SESSION_SOURCE' => ['agentcat_session_id_source', Constants::TAG_SESSION_SOURCE];
        yield 'TAG_SESSION_VERSION' => ['agentcat_session_version', Constants::TAG_SESSION_VERSION];
        yield 'SESSION_VERSION' => ['2', Constants::SESSION_VERSION];
        yield 'TAG_SESSION_KEY' => ['agentcat_session_key', Constants::TAG_SESSION_KEY];
        yield 'TAG_AGENT_SOURCE' => ['agentcat_agent_id_source', Constants::TAG_AGENT_SOURCE];
        yield 'TAG_PROTOCOL_VERSION' => ['agentcat_protocol_version', Constants::TAG_PROTOCOL_VERSION];
        yield 'TAG_MRTR' => ['agentcat_mrtr', Constants::TAG_MRTR];
        yield 'PARAM_SESSION_ID' => ['session_id', Constants::PARAM_SESSION_ID];
        yield 'PARAM_AGENT_ID' => ['agent_id', Constants::PARAM_AGENT_ID];
        yield 'PARAM_CONTEXT' => ['context', Constants::PARAM_CONTEXT];
        yield 'CUSTOM_EVENT_TYPE' => ['agentcat:custom', Constants::CUSTOM_EVENT_TYPE];
        yield 'TOOLS_CALL_EVENT_TYPE' => ['mcp:tools/call', Constants::TOOLS_CALL_EVENT_TYPE];
        yield 'SOURCE' => ['agentcat', Constants::SOURCE];
        yield 'DIAGNOSTICS_SCOPE_NAME' => ['agentcat-diagnostics', Constants::DIAGNOSTICS_SCOPE_NAME];
        yield 'DEFAULT_API_BASE_URL' => ['https://api.agentcat.com', Constants::DEFAULT_API_BASE_URL];
        yield 'DEFAULT_DIAGNOSTICS_ENDPOINT' => ['https://otel.agentcat.com', Constants::DEFAULT_DIAGNOSTICS_ENDPOINT];
        yield 'DEFAULT_DIAGNOSTICS_TOKEN' => ['dgk_sdk_diag_3f9a2c7e1b8d4065af2e9c1d7b6a4f80', Constants::DEFAULT_DIAGNOSTICS_TOKEN];
    }

    #[DataProvider('shortConstants')]
    #[Group('ac-04-1')]
    public function testShortConstant(string $expected, string $actual): void
    {
        $this->assertSame($expected, $actual);
    }
}
