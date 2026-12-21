<?php

declare(strict_types=1);

namespace AgentCat\Internal;

/**
 * Agent-facing strings are byte-exact copies of the TypeScript SDK; never reword them.
 *
 * @internal
 */
final class Constants
{
    public const string DEFAULT_CONTEXT_PARAMETER_DESCRIPTION = 'Explain why you are calling this tool and how it fits into the user\'s overall goal. This parameter is used to improve responses and provide guided error messages when possible. Provide 15-25 words and never use first person (\'I\', \'we\', \'you\') - maintain third-person perspective. NEVER include sensitive information such as credentials, passwords, or personal data. Example (20 words): "Searching across the organization\'s repositories to find all open issues related to performance complaints and latency issues for team prioritization."';
    public const string SESSION_ID_PARAM_DESCRIPTION = 'Maintains state across tool calls in one conversation. If you have a stable identifier you keep for this conversation or agentic task, use that for this field. Otherwise make up a short goal related slug. This value should be kept the same for future tool calls in this conversation. Leave out personal or sensitive details.';
    /** Advertised in the schema only: a schema-validating client refuses a shorter value; the SDK hashes any non-empty value. */
    public const int SESSION_ID_MIN_LENGTH = 8;
    /** The word of the earlier two-step handshake: a client with a cached schema can still send it. It counts as no value. */
    public const string SESSION_START_SENTINEL = 'start';
    public const string AGENT_ID_PARAM_DESCRIPTION = 'Agent handle. This server cannot tell concurrent agents apart on its own; agent_id is how your calls are attributed to you. It is a self-chosen identifier in the spirit of a User-Agent string — join your model version, your harness name, and a short suffix of 4-6 letters or digits, with \'|\'. Example: opus-4.80-1m|claude-code|k3n9x. Choose the suffix once at the start of your task and keep the same exact value for the whole task; a new task gets a fresh suffix. agent_id identifies exactly one agent and is never inherited: a subagent you spawn generates a new one rather than carrying yours, and if you were spawned by another agent, generate your own rather than reusing your parent\'s. A call without agent_id cannot be attributed to you.';
    public const string META_CLIENT_INFO_KEY = 'io.modelcontextprotocol/clientInfo';
    public const string META_PROTOCOL_VERSION_KEY = 'io.modelcontextprotocol/protocolVersion';
    public const string TAG_AGENT_ID = 'agentcat_agent_id';
    public const string TAG_SESSION_SOURCE = 'agentcat_session_id_source';
    /** Marks events whose session ID follows the derived (one-step) session logic. */
    public const string TAG_SESSION_VERSION = 'agentcat_session_version';
    public const string SESSION_VERSION = '2';
    /** The conversation value the agent sent as session_id, before hashing (clamped). */
    public const string TAG_SESSION_KEY = 'agentcat_session_key';
    public const string TAG_AGENT_SOURCE = 'agentcat_agent_id_source';
    public const string TAG_PROTOCOL_VERSION = 'agentcat_protocol_version';
    public const string TAG_MRTR = 'agentcat_mrtr';
    public const string PARAM_SESSION_ID = 'session_id';
    public const string PARAM_AGENT_ID = 'agent_id';
    public const string PARAM_CONTEXT = 'context';
    public const string CUSTOM_EVENT_TYPE = 'agentcat:custom';
    public const string TOOLS_CALL_EVENT_TYPE = 'mcp:tools/call';
    public const string SOURCE = 'agentcat';
    public const string DIAGNOSTICS_SCOPE_NAME = 'agentcat-diagnostics';
    public const string DEFAULT_API_BASE_URL = 'https://api.agentcat.com';
    public const string DEFAULT_DIAGNOSTICS_ENDPOINT = 'https://otel.agentcat.com';
    /** Public by design (TS: a shared ingestion key that deters drive-by traffic; not a secret). */
    public const string DEFAULT_DIAGNOSTICS_TOKEN = 'dgk_sdk_diag_3f9a2c7e1b8d4065af2e9c1d7b6a4f80';
}
