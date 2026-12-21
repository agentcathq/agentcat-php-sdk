# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.3.0] - 2026-12-21

### Behavior changes

- **Sessions take one step.** The agent sends one `session_id` value for the whole conversation. The SDK derives the `ses_` session ID from that value, your project ID, the identified user (when `identify` resolves one) and the UTC date. The agent no longer sends `start` and waits for an issued ID. The SDK derives the session ID after `identify` and before `redactEvent`. A number is a value too: `1767225600000` gives the same session ID as the string `1767225600000`.
- **Tool results are unchanged.** The SDK adds nothing to `content` or `structuredContent` and does not edit a declared `outputSchema`. The `[session_id issued …]` text block and the `mcp_session` field are gone. A `ResponseEvent` listener of `mcp/sdk` now sees a result type of your own as your handler returned it.
- A call with no usable `session_id` publishes its event without a session ID, and AgentCat assigns the session. The SDK no longer creates a random session ID. A missing or empty value, `start` (in any case) and a value that is not a string or a number count as no usable value.
- The same applies when `resolveSessionId` returns nothing, returns a blank string or throws.
- The injected `session_id` input has `minLength: 8` and no `pattern`.
- New event tags: `agentcat_session_version` and `agentcat_session_key`. The tag `agentcat_session_id_source` is now `supplied`, `omitted`, `hook` or `foreign`.

### Added

- `get_more_tools` has a `title`, `Get More Tools`.
- The `getMoreToolsSecuritySchemes` option sets `_meta.securitySchemes` on `get_more_tools`. In Laravel and Symfony, the configuration key is `get_more_tools_security_schemes`. Submitting your server for an app directory review? Set `getMoreToolsSecuritySchemes` so that `get_more_tools` declares the same sign-in as your other tools. Without the option, the SDK copies the schemes when all of your tools declare the same ones. When `mcp/sdk` or `laravel/mcp` lists the tools in pages, the SDK compares the tools of the last page only.

### Changed

- The descriptions of the injected inputs and of `get_more_tools` have new text.

### Migration

- If your code or tests read `mcp_session` or the issued-ID text block from a result, remove that code.
- If your tests compare tool input schemas or descriptions, update them.
- A conversation that crosses UTC midnight becomes two sessions.

## [1.2.1] - 2026-11-26

### Security

- The SDK now masks sensitive values in every event before the event leaves your server. It tests each key in `parameters`, `response` and `error`, at any depth. When the key names a secret, the SDK keeps the key and replaces the value with `[redacted]`. A key names a secret when it is a known credential header (`authorization`, `cookie`, `x-api-key` and others) or has a word such as `token`, `secret`, `password`, `signature` or `api-key`, in any spelling (`X-Api-Key`, `HTTP_X_API_KEY`, `xApiKey`). Before, the SDK sent the HTTP headers of each MCP request as received, in `parameters.extra.requestInfo.headers`. Tool arguments and results under such key names lose their values too, for example `pageToken` and `auth_type`. `null`, `true` and `false` stay. No option turns the mask off (#44).

## [1.2.0] - 2026-11-17

### Added

- The server info heartbeat: after a `tools/list` request under PHP-FPM, and about once an hour in a Laravel Octane or Symfony Runtime worker, AgentCat calls the server's own list handlers after the response and sends the server's name, version, title, instructions and its lists of tools, resources, resource templates and prompts to AgentCat, with `redactSensitiveInformation` applied to the text. A stdio server and a SAPI that sends the response only when the script ends send none.

### Fixed

- `AgentCat::track()` works with `mcp/sdk` 0.10, which moved `Mcp\Server` to `Mcp\Server\Server` and moved other classes that AgentCat uses to new namespaces.
  AgentCat also reads the request params and the tool arguments that `mcp/sdk` 0.10 passes as objects: a strict input schema of a tool no longer rejects the `session_id`, `agent_id` and `context` arguments that AgentCat injects, and a tool result without `structuredContent` keeps it absent.

## [1.1.0] - 2026-10-23

### Added

- `AgentCat::track()` takes the `Mcp\Server` built from a Builder, and a Builder after `build()` or `buildStateless()`, so `track()` can come before or after them.
  A server tracked after `build()` gives no event for a call to an unknown tool, a call whose arguments fail the tool's schema, or a call that a `tools/call` handler of your own answers; with a reference handler of your own (`setReferenceHandler()`), track the Builder before `build()`.

### Changed

- AgentCat's request handlers come before every handler of the Builder, wherever `track()` is in your code.
  A `tools/call` or `tools/list` handler that you add with `addRequestHandler()` before `track()`, or in a compiler pass of your own in Symfony, is now tracked: its listing gets AgentCat's parameters and `get_more_tools`, and each call gives an event.
- With `setReferenceHandler()` after `track()`, the error event of a failing tool now carries the tool's exception.

## [1.0.0] - 2026-10-22

### Added

- `AgentCat::track()` and the `mcp/sdk` adapter: one call on the `Mcp\Server\Builder` tracks every tool of the server.
- The `laravel/mcp` bridge: every server of a Laravel application is tracked, with `config/agentcat.php` and `php artisan agentcat:install`.
- The Symfony bundle, `AgentCat\Symfony\AgentCatBundle`, for `symfony/mcp-bundle` servers.
- The `session_id`, `agent_id` and `context` parameters that AgentCat injects into each tool, and the `get_more_tools` tool.
- The hooks: `identify`, `resolveSessionId`, `eventTags`, `eventProperties`, `redactSensitiveInformation` and `redactEvent`.
- Custom events, with `AgentCat::publishCustomEvent()`.
- The four exporters: OpenTelemetry (OTLP), Datadog, Sentry and PostHog.
- Diagnostics, which send AgentCat the SDK's own log lines to find broken installs, and their opt-out (`disableDiagnostics`, `AGENTCAT_DISABLE_DIAGNOSTICS`).
- Delivery after the response on every runtime: the client has its answer before AgentCat runs the hooks and sends the events.
- `AgentCat::fake()` for your own tests, with `assertTracked()`, `assertNothingTracked()`, `assertTrackedCount()` and `assertCustomEventPublished()`.

### Changed

- AgentCat reads `tools/list` pages until it finds the called tool, so a tool on a later page keeps its own parameters.
  The TypeScript SDK reads only the first page, and for a tool on a later page it guesses which arguments to remove: the guess can remove the tool's own `session_id` or `context` argument.
  Under PHP-FPM and the other runtimes that serve each request in a fresh process, your own `tools/list` handler (one that you add to the server, or a `laravel/mcp` class that answers `tools/list`) then runs once for each page that AgentCat reads during a `tools/call`, so its queries, metrics and log lines repeat that many times.
  A call to the last-page tool of a 300-tool `laravel/mcp` server takes 57.6 ms (2.7 ms before); a call to a page-1 tool costs the same as before.

[Unreleased]: https://github.com/agentcathq/agentcat-php-sdk/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/agentcathq/agentcat-php-sdk/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/agentcathq/agentcat-php-sdk/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/agentcathq/agentcat-php-sdk/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/agentcathq/agentcat-php-sdk/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/agentcathq/agentcat-php-sdk/releases/tag/v1.0.0
