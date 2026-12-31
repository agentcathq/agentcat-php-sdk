<?php

declare(strict_types=1);

namespace AgentCat\Tests\Integration\Symfony;

use AgentCat\AgentCat;
use AgentCat\CustomEvent;
use AgentCat\Internal\Delivery\EventQueue;
use AgentCat\Internal\Diagnostics\Diagnostics;
use AgentCat\Internal\Json\Json;
use AgentCat\Internal\Logging\Log;
use AgentCat\Internal\Tools\GetMoreTools;
use AgentCat\Internal\Transport\Delivery;
use AgentCat\Tests\Support\Environment;
use AgentCat\Tests\Support\JsonAssert;
use AgentCat\Tests\Support\Laravel\InvokableIdentify;
use AgentCat\Tests\Support\MemoryLogger;
use AgentCat\Tests\Support\Symfony\CustomerCallHandler;
use AgentCat\Tests\Support\Symfony\DefinitionsProbe;
use AgentCat\Tests\Support\Symfony\FailingHook;
use AgentCat\Tests\Support\Symfony\HandlersCallShape;
use AgentCat\Tests\Support\Symfony\SymfonyTestCase;
use AgentCat\Tests\Support\Symfony\TestKernel;
use AgentCat\Tests\Support\ToolCalls;
use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Mcp\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Every symfony/mcp-bundle server of an application is tracked once `AgentCatBundle` is registered (D27, D53, D55,
 * D61). Each test boots its own kernel, which compiles a container: 0.2 to 0.3 s measured on PHP 8.3 and 8.5 (about
 * 0.5 s for the first kernel of a process), and about 0.4 s for the tests that compare with a kernel without AgentCat.
 */
final class BundleTest extends SymfonyTestCase
{
    private const string PROJECT = 'proj_bbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const string OTHER_PROJECT = 'proj_ppppppppppppppppppppppppppp';

    private const string SESSION = 'ses_bbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const array ON = ['enabled' => 'true', 'project_id' => self::PROJECT];

    private const string OWN = 'ERROR: Tool "own" already declares a \'session_id\' parameter.';

    private const string MISSING_IDENTIFY = 'Error: identify callback threw - Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException: Service "app.missing_identify" not found';

    /** The variables that these tests name in `%env()%` values; cleared before each test and put back after it. */
    private const array VARIABLES = ['AGENTCAT_TEST_EXCLUDE', 'AGENTCAT_TEST_LOGGER', 'AGENTCAT_TEST_IDENTIFY'];

    private const string LITERAL_ID = 'WARN: AgentCat option "agentcat.%s" must be a literal service ID, not an environment variable; the default is used';

    private ?Environment $variables = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->variables = Environment::clear(...self::VARIABLES);
    }

    #[\Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->variables?->restore();
    }

    #[MaximumDuration(1000)]
    public function testEveryServerIsTrackedWithNoCode(): void
    {
        $kernel = $this->kernel(agentcat: self::ON);

        $tools = $this->http($kernel)->listTools()->tools;

        $this->assertIsArray($tools);
        $this->assertSame(GetMoreTools::NAME, JsonAssert::at(end($tools), 'name'));
    }

    /**
     * Booting, and a console command that builds no MCP server, track nothing, so they get no diagnostics and no signal
     * handlers, as Laravel's `artisan list`.
     */
    #[MaximumDuration(1000)]
    public function testBootingAndACommandTrackNothing(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $handlers = $this->signalHandlers();
        $kernel = $this->kernel(agentcat: self::ON);
        $console = new Application($kernel);
        $console->setAutoExit(false);
        $output = new BufferedOutput();

        $exit = $console->run(new ArrayInput(['command' => 'list']), $output);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('debug:mcp', $output->fetch()); // the bundle's command, listed without building a server
        $this->assertSame([], $logger->messages());
        $this->assertFalse(EventQueue::global()->hasWork());
        $this->assertFalse(Diagnostics::enabled());
        $this->assertSame($handlers, $this->signalHandlers());
    }

    /** Every key of the `agentcat` configuration explains itself in `config:dump-reference`. */
    #[MaximumDuration(1000)]
    public function testEveryKeyOfTheReferenceHasAnInfoText(): void
    {
        $console = new Application($this->kernel(agentcat: self::ON));
        $console->setAutoExit(false);
        $output = new BufferedOutput();

        $exit = $console->run(new ArrayInput(['command' => 'config:dump-reference', 'name' => 'agentcat']), $output);
        $lines = explode("\n", $output->fetch());

        $this->assertSame(0, $exit);
        $bare = [];
        foreach ($lines as $index => $line) {
            if (1 === preg_match('/^    ([a-z_]+):/', $line, $key) && !str_starts_with($lines[$index - 1] ?? '', '    #')) {
                $bare[] = $key[1];
            }
        }
        $this->assertSame([], $bare);
        $dump = implode("\n", $lines);
        $this->assertSame(5, substr_count($dump, 'Takes true, false, 1, 0, yes, no, on, off or an %env()% value.'), 'every bool key states the accepted words');
        $this->assertStringContainsString('Adds an agent_id parameter to your tools, to tell agents apart. Default: false. Takes true, false', $dump);
        $this->assertStringContainsString('Keeps AgentCat from installing its SIGTERM and SIGINT handlers in CLI servers. Default: false. Takes true, false', $dump);
    }

    /** The container builds the server once, so its Builder is tracked once, for every request of the container. */
    #[MaximumDuration(1000)]
    public function testTheServerIsTrackedOncePerContainer(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $http = $this->http($this->kernel(agentcat: self::ON));

        $http->listTools();
        $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        $http->listTools();

        $started = array_filter($logger->messages(), static fn(string $line): bool => str_starts_with($line, 'AgentCat setup started'));
        $this->assertSame(['AgentCat setup started | project ' . self::PROJECT . ' | sdk mcp-sdk/builder | signals mcpSdkBuilder'], array_values($started));
    }

    /** AgentCat's handler goes first and delegates to the customer's `tools/call` handler, which answers; one event. */
    #[MaximumDuration(1000)]
    public function testACustomerToolsCallHandlerRunsAfterAgentCats(): void
    {
        $kernel = $this->kernel(agentcat: self::ON, services: [CustomerCallHandler::class => CustomerCallHandler::class]);
        $http = $this->http($kernel);
        $http->listTools();

        $answer = $http->callTool('echo', ['msg' => 'hi', 'context' => 'why', 'session_id' => self::SESSION]);

        $this->assertSame([['msg' => 'hi']], ToolCalls::of(CustomerCallHandler::RECORDED_AS));
        $this->assertSame([], ToolCalls::of('echo'));
        $this->assertSame('customer', $this->text($answer, 0));
        $this->assertCount(1, $this->deliveries());
    }

    /**
     * The shape of the `addRequestHandlers` call (null: the bundle's own), and the events of one tool call.
     *
     * @return iterable<string, array{(\Closure(TaggedIteratorArgument): array<array-key, mixed>)|null, int}>
     */
    public static function handlersCalls(): iterable
    {
        yield 'the bundle\'s own shape' => [null, 1];
        yield 'a named argument' => [static fn(TaggedIteratorArgument $handlers): array => ['$handlers' => $handlers], 1];
        yield 'a list of services' => [static fn(TaggedIteratorArgument $handlers): array => [[new Reference(CustomerCallHandler::class)]], 1];
    }

    /**
     * With a compiled container, an `addRequestHandlers` call of another shape stays where it is, before AgentCat's
     * track(). AgentCat's handlers still come first: the customer's handler answers, and AgentCat records the call.
     *
     * @param (\Closure(TaggedIteratorArgument): array<array-key, mixed>)|null $shape
     */
    #[DataProvider('handlersCalls')]
    #[MaximumDuration(1000)]
    public function testTheCustomersHandlersAnswerWhateverTheShapeOfTheirCall(?\Closure $shape, int $events): void
    {
        $kernel = $this->kernel(agentcat: self::ON, services: [CustomerCallHandler::class => CustomerCallHandler::class], before: $shape instanceof \Closure ? new HandlersCallShape($shape) : null);
        $http = $this->http($kernel);
        $tools = $http->listTools()->tools;

        $answer = $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame('customer', $this->text($answer, 0));
        $this->assertSame([], ToolCalls::of('echo'));
        $this->assertIsArray($tools);
        $this->assertSame(GetMoreTools::NAME, JsonAssert::at(end($tools), 'name'));
        $this->assertCount($events, $this->deliveries());
    }

    /** A customer's handler answers a call without a session as it would without AgentCat: AgentCat adds no block. */
    #[MaximumDuration(1000)]
    public function testACustomerHandlersAnswerIsUnchanged(): void
    {
        $kernel = $this->kernel(agentcat: self::ON, services: [CustomerCallHandler::class => CustomerCallHandler::class]);
        $http = $this->http($kernel);
        $http->listTools();

        $answer = $http->callTool('echo', ['msg' => 'hi', 'session_id' => 'start']);

        $this->assertSame('customer', $this->text($answer, 0));
        $this->assertCount(1, $this->contentOf($answer));
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>|null, string|null}> */
    public static function exclusions(): iterable
    {
        $hyphen = ['servers' => ['my-conformance' => TestKernel::CONFORMANCE]];
        yield 'a list' => [['exclude_servers' => ['conformance']], null, null];
        yield 'a string' => [['exclude_servers' => 'conformance'], null, null];
        yield 'a name with a hyphen' => [['exclude_servers' => ['my-conformance']], $hyphen, null];
        yield 'a variable' => [['exclude_servers' => '%env(AGENTCAT_TEST_EXCLUDE)%'], null, 'conformance'];
        yield 'a variable in a list' => [['exclude_servers' => ['internal', '%env(AGENTCAT_TEST_EXCLUDE)%']], null, 'conformance'];
        yield 'a csv variable' => [['exclude_servers' => '%env(csv:AGENTCAT_TEST_EXCLUDE)%'], null, 'internal,conformance'];
        yield 'a variable with a hyphen' => [['exclude_servers' => '%env(AGENTCAT_TEST_EXCLUDE)%'], $hyphen, 'my-conformance'];
    }

    /**
     * D53 by `mcp.servers` name: a name written in the configuration when the container compiles, a name from an
     * environment variable when the server is built (it then gets no AgentCat handler, as without AgentCat).
     *
     * @param array<string, mixed>      $exclusion
     * @param array<string, mixed>|null $mcp
     */
    #[DataProvider('exclusions')]
    #[MaximumDuration(2000)]
    public function testAnExcludedServerIsLeftAlone(array $exclusion, ?array $mcp, ?string $variable): void
    {
        if ($variable !== null) {
            putenv('AGENTCAT_TEST_EXCLUDE=' . $variable);
        }

        $this->assertUntouched([...self::ON, ...$exclusion], $mcp);
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function writtenNames(): iterable
    {
        yield 'a list' => [[5, 'conformance', 'my-third', '%env(AGENTCAT_TEST_EXCLUDE)%'], true];
        yield 'a string' => ['conformance', false];
    }

    /**
     * A name written in the configuration leaves the builder's definition as it is (no configurator), one from an
     * environment variable reaches the configurator, which leaves the server untracked. An entry that is no name never
     * fails the compile.
     */
    #[DataProvider('writtenNames')]
    #[MaximumDuration(1000)]
    public function testAWrittenNameIsRemovedWhenTheContainerCompiles(mixed $exclusion, bool $thirdExcluded): void
    {
        putenv('AGENTCAT_TEST_EXCLUDE=second');
        $probe = new DefinitionsProbe();

        $this->kernel(agentcat: [...self::ON, 'exclude_servers' => $exclusion], probe: $probe, mcp: ['servers' => [...TestKernel::TWO_SERVERS['servers'], 'my-third' => ['name' => 'third-server', 'http' => ['path' => '/mcp/third']] + TestKernel::CONFORMANCE]]);

        $third = array_key_exists('my-third', $probe->builders) ? 'my-third' : 'my_third';
        $this->assertEquals([
            'conformance' => null,
            'second' => [new Reference('agentcat.builder_configurator.second'), 'configure'],
            $third => $thirdExcluded ? null : [new Reference('agentcat.builder_configurator.' . $third), 'configure'],
        ], array_map(static fn(array $builder): mixed => $builder['configurator'], $probe->builders));
    }

    /** A variable that names another server excludes nothing here. */
    #[MaximumDuration(1000)]
    public function testAVariableThatNamesAnotherServerLeavesThisOneTracked(): void
    {
        putenv('AGENTCAT_TEST_EXCLUDE=internal');
        $kernel = $this->kernel(agentcat: [...self::ON, 'exclude_servers' => '%env(AGENTCAT_TEST_EXCLUDE)%']);

        $tools = $this->http($kernel)->listTools()->tools;

        $this->assertIsArray($tools);
        $this->assertSame(GetMoreTools::NAME, JsonAssert::at(end($tools), 'name'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function wrongExclusions(): iterable
    {
        yield 'a value' => ['%env(int:AGENTCAT_TEST_EXCLUDE)%', '5', 'WARN: AgentCat option "agentcat.exclude_servers" must be array or string, got int; the default is used'];
        yield 'an entry' => ['%env(json:AGENTCAT_TEST_EXCLUDE)%', '["internal", 7]', 'WARN: AgentCat option "agentcat.exclude_servers.1" must be string, got int; the entry is ignored'];
    }

    /** As Laravel's `exclude`: a value or an entry of a wrong type logs one line, and excludes nothing. */
    #[DataProvider('wrongExclusions')]
    #[MaximumDuration(1000)]
    public function testAVariableOfAWrongTypeLogsOneLine(string $exclusion, string $variable, string $line): void
    {
        putenv('AGENTCAT_TEST_EXCLUDE=' . $variable);
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: [...self::ON, 'exclude_servers' => $exclusion]);

        $tools = $this->http($kernel)->listTools()->tools;

        $this->assertIsArray($tools);
        $this->assertSame(GetMoreTools::NAME, JsonAssert::at(end($tools), 'name'));
        $this->assertSame([$line], array_values(array_filter($logger->messages(), static fn(string $line): bool => str_starts_with($line, 'WARN:'))));
    }

    #[MaximumDuration(1000)]
    public function testAnExclusionLeavesTheOtherServersTracked(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'exclude_servers' => ['conformance']], mcp: TestKernel::TWO_SERVERS);

        $tools = $this->http($kernel, '/mcp/second')->listTools()->tools;

        $this->assertIsArray($tools);
        $this->assertSame(GetMoreTools::NAME, JsonAssert::at(end($tools), 'name'));
    }

    /** D31: under PHPUnit, AgentCat is off unless `enabled` says otherwise. */
    #[MaximumDuration(2000)]
    public function testWithoutASwitchInATestTheServerIsLeftAlone(): void
    {
        $this->assertUntouched(['project_id' => self::PROJECT]);
    }

    /** D44: a false value turns AgentCat off, also where AGENTCAT_ENABLED turns it on. */
    #[MaximumDuration(2000)]
    public function testWithAgentCatOffTheServerIsLeftAlone(): void
    {
        putenv('AGENTCAT_ENABLED=true');

        $this->assertUntouched(['enabled' => false, 'project_id' => self::PROJECT]);
    }

    /** D61: the log directory is made for the first line only, so AgentCat off makes none. */
    #[MaximumDuration(1000)]
    public function testWithAgentCatOffNoLogDirectoryIsMade(): void
    {
        $kernel = $this->kernel(agentcat: ['enabled' => false, 'project_id' => self::PROJECT]);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi']);

        $this->assertDirectoryDoesNotExist($kernel->getLogDir());
    }

    /** `AGENTCAT_ENABLED=maybe` gives one line, and the D31 default (off under PHPUnit). */
    #[MaximumDuration(2000)]
    public function testAnUnknownEnabledWordLogsOneLineAndLeavesTheServerAlone(): void
    {
        putenv('AGENTCAT_ENABLED=maybe');

        $lines = $this->assertUntouched([], logs: true);

        $this->assertSame(['WARN: AgentCat config "agentcat.enabled" is "maybe", not one of true, 1, yes, on, false, 0, no, off; the default is used'], $lines);
    }

    #[MaximumDuration(1000)]
    public function testAServerCanGoToItsOwnProject(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'projects' => ['conformance' => self::OTHER_PROJECT]]);
        $http = $this->http($kernel);
        $http->listTools();

        $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([self::OTHER_PROJECT], $this->projects());
    }

    /** D53: two servers of one application send to two projects. */
    #[MaximumDuration(1000)]
    public function testTwoServersSendToTwoProjects(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'projects' => ['second' => self::OTHER_PROJECT]], mcp: TestKernel::TWO_SERVERS);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        $this->http($kernel, '/mcp/second')->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $events = array_map(static fn(Delivery $delivery): mixed => Json::decode($delivery->body), $this->deliveries());
        $this->assertSame([[self::PROJECT, 'conformance-server'], [self::OTHER_PROJECT, 'second-server']], array_map(static fn(mixed $event): array => [JsonAssert::at($event, 'project_id'), JsonAssert::at($event, 'server_name')], $events));
    }

    /** A projects entry from an unset variable resolves to null at runtime: the server goes to `project_id`. */
    #[MaximumDuration(1000)]
    public function testANullProjectEntryGoesToTheProjectId(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'projects' => ['conformance' => '%env(default::AGENTCAT_BILLING_PROJECT_ID)%', 'second' => self::OTHER_PROJECT]], mcp: TestKernel::TWO_SERVERS);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([self::PROJECT], $this->projects());
    }

    #[MaximumDuration(1000)]
    public function testAProjectsKeyWithAHyphenNamesTheServer(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'projects' => ['my-conformance' => self::OTHER_PROJECT]], mcp: ['servers' => ['my-conformance' => TestKernel::CONFORMANCE]]);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([self::OTHER_PROJECT], $this->projects());
    }

    #[MaximumDuration(1000)]
    public function testHyphenAndUnderscoreServersKeepSeparateProjects(): void
    {
        $kernel = $this->kernel(
            agentcat: [...self::ON, 'projects' => ['my-conformance' => self::OTHER_PROJECT, 'my_conformance' => null]],
            mcp: ['servers' => [
                'my-conformance' => TestKernel::CONFORMANCE,
                'my_conformance' => ['name' => 'second-server', 'http' => ['path' => '/mcp/second']] + TestKernel::CONFORMANCE,
            ]],
        );

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        $this->http($kernel, '/mcp/second')->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([self::OTHER_PROJECT, self::PROJECT], $this->projects());
    }

    /** The bundle's own keys: each of a wrong type logs one line, once, and its default is used. */
    #[MaximumDuration(1000)]
    public function testBundleKeysOfAWrongTypeLogOneLineEachAndFallBack(): void
    {
        putenv('AGENTCAT_PROJECT_ID=' . self::PROJECT); // the default of a project_id that is no string
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: ['enabled' => true, 'project_id' => 12345, 'projects' => ['conformance' => 7, 'second' => self::OTHER_PROJECT], 'logger' => 5, 'diagnostics_endpoint' => 5, 'diagnostics_token' => false], mcp: TestKernel::TWO_SERVERS);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        $this->http($kernel, '/mcp/second')->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([
            'WARN: AgentCat option "agentcat.project_id" must be string or null, got int; the default is used',
            'WARN: AgentCat option "agentcat.projects.conformance" must be string or null, got int; the entry is ignored',
            'WARN: AgentCat option "agentcat.logger" must be string or null, got int; the default is used',
            'WARN: AgentCat option "agentcat.diagnostics_endpoint" must be string or null, got int; the default is used',
            'WARN: AgentCat option "agentcat.diagnostics_token" must be string or null, got bool; the default is used',
        ], array_values(array_filter($logger->messages(), static fn(string $line): bool => str_starts_with($line, 'WARN:'))));
        $this->assertSame([self::PROJECT, self::OTHER_PROJECT], $this->projects());
    }

    /** `enable_tracing: '%env(AGENTCAT_ENABLE_TRACING)%'` with `AGENTCAT_ENABLE_TRACING=0` turns tracing off. */
    #[MaximumDuration(1000)]
    public function testAZeroFromTheEnvironmentTurnsTracingOff(): void
    {
        $tracing = Environment::clear('AGENTCAT_ENABLE_TRACING');
        putenv('AGENTCAT_ENABLE_TRACING=0');
        try {
            $kernel = $this->kernel(agentcat: [...self::ON, 'enable_tracing' => '%env(AGENTCAT_ENABLE_TRACING)%']);

            $answer = $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => 'start']);
        } finally {
            $tracing->restore();
        }

        $this->assertSame('echo: hi', $this->text($answer, 0));
        $this->assertSame([], $this->deliveries());
    }

    /** D55: a hook is the ID of an invokable service, resolved when the hook runs. */
    #[MaximumDuration(1000)]
    public function testAHookIsAServiceOfTheContainer(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'identify' => 'app.identify'], services: ['app.identify' => new InvokableIdentify('from-the-container')]);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame(['from-the-container'], $this->fields('identify_actor_given_id'));
    }

    /** @return iterable<string, array{string}> */
    public static function hooks(): iterable
    {
        foreach (['identify', 'resolve_session_id', 'event_tags', 'event_properties', 'redact_sensitive_information', 'redact_event'] as $hook) {
            yield $hook => [$hook];
        }
    }

    /** D55: each hook key names a service; what the service throws reaches the hook guard's line (D32). */
    #[DataProvider('hooks')]
    #[MaximumDuration(1000)]
    public function testEveryHookIsAServiceOfTheContainer(string $hook): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: [...self::ON, $hook => 'app.hook'], services: ['app.hook' => new FailingHook($hook)]);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        EventQueue::global()->flush(1.0);

        $this->assertCount(1, array_filter($logger->messages(), static fn(string $line): bool => str_contains($line, 'RuntimeException: ' . $hook . ' ran')));
    }

    /**
     * The container knows a service by the ID written in the configuration: one from an environment variable is not
     * read, and one line says so. The default is used: AgentCat's own file.
     */
    #[MaximumDuration(1000)]
    public function testALoggerIdFromAVariableIsNotReadAndOneLineSaysSo(): void
    {
        putenv('AGENTCAT_TEST_LOGGER=app.agentcat_logger');
        $logger = new MemoryLogger();
        $kernel = $this->kernel(agentcat: [...self::ON, 'logger' => '%env(AGENTCAT_TEST_LOGGER)%'], services: ['app.agentcat_logger' => $logger]);

        $this->http($kernel)->listTools();

        $this->assertSame([], $logger->messages());
        $lines = $this->agentCatLines($kernel);
        $this->assertSame(sprintf(self::LITERAL_ID, 'logger'), $lines[0] ?? null);
        $this->assertCount(1, array_filter($lines, static fn(string $line): bool => str_contains($line, 'agentcat.logger')));
    }

    /** `%env(default::…)%` of an unset variable is an unset key: the default, no line. */
    #[MaximumDuration(1000)]
    public function testALoggerFromAnUnsetVariableIsTheDefault(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'logger' => '%env(default::AGENTCAT_TEST_LOGGER)%']);

        $this->http($kernel)->listTools();

        $this->assertSame('AgentCat setup started | project ' . self::PROJECT . ' | sdk mcp-sdk/builder | signals mcpSdkBuilder', $this->agentCatLines($kernel)[0] ?? null);
    }

    /** A hook ID from an environment variable: one line when the server is tracked, and the hook never runs. */
    #[MaximumDuration(1000)]
    public function testAHookIdFromAVariableIsNotReadAndOneLineSaysSo(): void
    {
        putenv('AGENTCAT_TEST_IDENTIFY=app.identify');
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: [...self::ON, 'identify' => '%env(AGENTCAT_TEST_IDENTIFY)%'], services: ['app.identify' => new InvokableIdentify('from-the-container')]);
        $http = $this->http($kernel);

        $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);
        $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame([[], []], array_map(static fn(Delivery $delivery): array => (array) JsonAssert::at(Json::decode($delivery->body), 'identify_data'), $this->deliveries()));
        $this->assertSame([sprintf(self::LITERAL_ID, 'identify')], array_values(array_filter($logger->messages(), static fn(string $line): bool => str_contains($line, 'identify'))));
    }

    /**
     * The HTTP context of a call is the RequestStack's main request, not the SAPI globals, with the headers the client
     * sent: not the `X-Php-Ob-Level` that Symfony's HttpKernel adds.
     */
    #[MaximumDuration(1000)]
    public function testTheEventCarriesTheRequestOfTheKernel(): void
    {
        $http = $this->http($this->kernel(agentcat: self::ON));
        $http->listTools();

        $http->request('tools/call', ['name' => 'echo', 'arguments' => ['msg' => 'hi', 'session_id' => self::SESSION]], ['X-Client' => 'kept']);

        $info = $this->fields('parameters', 'extra', 'requestInfo');
        $this->assertSame([['http://127.0.0.1/mcp/conformance', $http->sessionId(), 'kept']], array_map(static fn(mixed $info): array => [JsonAssert::at($info, 'url'), JsonAssert::at($info, 'headers', 'mcp-session-id'), JsonAssert::at($info, 'headers', 'x-client')], $info));
        $headers = JsonAssert::at($info, 0, 'headers');
        $this->assertInstanceOf(\stdClass::class, $headers);
        $this->assertObjectNotHasProperty('x-php-ob-level', $headers);
    }

    /** One tracker serves the container: its client and options are built once, so each bad value logs once. */
    #[MaximumDuration(1000)]
    public function testEachBadValueLogsOnceForEveryServer(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: ['enabled' => 'maybe', 'enable_report_missing' => 'maybe'], mcp: TestKernel::TWO_SERVERS);

        $this->http($kernel)->listTools();
        $this->http($kernel, '/mcp/second')->listTools();

        $this->assertSame([
            'WARN: AgentCat config "agentcat.enabled" is "maybe", not one of true, 1, yes, on, false, 0, no, off; the default is used',
            'WARN: AgentCat config "agentcat.enable_report_missing" is "maybe", not one of true, 1, yes, on, false, 0, no, off; the default is used',
        ], $logger->messages());
    }

    #[Group('ac-05-E5')]
    #[MaximumDuration(1000)]
    public function testTheToolsOwnExceptionIsRecordedThroughTheBundlesReferenceHandler(): void
    {
        $kernel = $this->kernel(agentcat: self::ON);
        $http = $this->http($kernel);
        $http->listTools();

        $http->callTool('boom', ['session_id' => self::SESSION]);

        $this->assertSame(['RuntimeException'], $this->fields('error', 'type'));
    }

    /** A fake records the calls of every server, whatever the configuration says. */
    #[MaximumDuration(1000)]
    public function testAFakeRecordsTheCallsWhateverTheConfigurationSays(): void
    {
        $fake = AgentCat::fake();
        $kernel = $this->kernel(agentcat: ['enabled' => false]);

        $this->http($kernel)->callTool('echo', ['msg' => 'hi']);

        $fake->assertTrackedCount(1);
        $this->assertSame([], $this->transport->deliveries);
        $this->assertDirectoryDoesNotExist($kernel->getLogDir()); // the fake's log keeps priority
    }

    /** D61: AgentCat's lines go to `%kernel.logs_dir%/agentcat.log`, not to the Builder's `mcp` logger. */
    #[MaximumDuration(1000)]
    public function testByDefaultTheLinesGoToTheirOwnFileInTheLogDirectory(): void
    {
        $kernel = $this->kernel(agentcat: self::ON);

        $this->http($kernel)->listTools();

        $this->assertStringContainsString('AgentCat setup started | project ' . self::PROJECT . ' | sdk mcp-sdk/builder', $this->agentCatLog($kernel));
        $this->assertStringContainsString(self::OWN, $this->agentCatLog($kernel));
        $this->assertSame(0o777 & ~umask(), fileperms($kernel->getLogDir()) & 0o777); // as Symfony creates its directories
        $mcp = $kernel->getContainer()->get('logger');
        $this->assertInstanceOf(MemoryLogger::class, $mcp);
        $this->assertNotSame([], $mcp->messages()); // mcp/sdk's own lines
        $this->assertSame([], array_intersect($this->agentCatLines($kernel), $mcp->messages()));
    }

    /** D61: `logger` names the PSR-3 logger service of AgentCat's lines, for example `monolog.logger.mcp`. */
    #[MaximumDuration(1000)]
    public function testALoggerServiceGetsTheLines(): void
    {
        $logger = new MemoryLogger();
        $kernel = $this->kernel(agentcat: [...self::ON, 'logger' => 'app.agentcat_logger'], services: ['app.agentcat_logger' => $logger]);

        $this->http($kernel)->listTools();

        $this->assertContains('AgentCat setup started | project ' . self::PROJECT . ' | sdk mcp-sdk/builder | signals mcpSdkBuilder', $logger->messages());
        $this->assertSame([], array_values(array_filter($logger->messages(), static fn(string $line): bool => str_contains($line, 'agentcat.logger'))));
        $this->assertDirectoryDoesNotExist($kernel->getLogDir());
    }

    /** A logger that the application chose (`Log::setLogger()`, a fake's) keeps the lines: the key is not read then. */
    #[MaximumDuration(1000)]
    public function testAChosenLoggerLeavesTheLoggerKeyUnread(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: [...self::ON, 'logger' => 'app.missing_logger']);

        $this->http($kernel)->listTools();

        $this->assertContains('AgentCat setup started | project ' . self::PROJECT . ' | sdk mcp-sdk/builder | signals mcpSdkBuilder', $logger->messages());
        $this->assertSame([], array_values(array_filter($logger->messages(), static fn(string $line): bool => str_contains($line, 'agentcat.logger'))));
    }

    /** @return iterable<string, array{string}> */
    public static function badLoggers(): iterable
    {
        yield 'a missing service' => ['app.missing_logger'];
        yield 'a service that is no logger' => ['request_stack'];
    }

    /** D61: a `logger` that names no logger logs one line to the file and never breaks a request. */
    #[DataProvider('badLoggers')]
    #[MaximumDuration(1000)]
    public function testALoggerThatIsNoLoggerLogsOneLineToTheFile(string $id): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'logger' => $id]);
        $http = $this->http($kernel);

        $answer = $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $this->assertSame('echo: hi', $this->text($answer, 0));
        $lines = file($kernel->getLogDir() . '/agentcat.log', FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines);
        $this->assertStringEndsWith(sprintf(' WARN: AgentCat option "agentcat.logger" must be the ID of a PSR-3 logger service, got "%s"; the default is used', $id), $lines[0] ?? '');
        $this->assertCount(1, array_filter($lines, static fn(string $line): bool => str_contains($line, 'agentcat.logger')));
        $this->assertStringContainsString('AgentCat setup started | project ' . self::PROJECT, $lines[1] ?? '');
    }

    /**
     * D32: a configuration that cannot be read at runtime (a variable without a default that is not set) leaves the
     * server untracked with one line, and the request answers.
     */
    #[MaximumDuration(1000)]
    public function testAConfigurationThatCannotBeReadLeavesTheServerUntracked(): void
    {
        $kernel = $this->kernel(agentcat: [...self::ON, 'project_id' => '%env(AGENTCAT_UNSET_PROJECT_ID)%']);
        $http = $this->http($kernel);

        $tools = $http->listTools()->tools;

        $this->assertIsArray($tools);
        $this->assertSame('own', JsonAssert::at(end($tools), 'name'));
        $this->assertSame(['Warning: Failed to track server - Symfony\Component\DependencyInjection\Exception\EnvNotFoundException: Environment variable not found: "AGENTCAT_UNSET_PROJECT_ID".'], $this->agentCatLines($kernel));
    }

    /**
     * D32: after a configuration that cannot be read, a custom event for the server, as a tool publishes it, logs one
     * line instead of throwing into the tool: the tracker marks the process, as `Client::track()` does on its own
     * failures.
     */
    #[MaximumDuration(1000)]
    public function testACustomEventForTheServerOfAConfigurationThatCannotBeReadLogsALine(): void
    {
        putenv('AGENTCAT_ENABLED=true'); // the shared client publishes: the configuration that would say so cannot be read
        $kernel = $this->kernel(agentcat: [...self::ON, 'project_id' => '%env(AGENTCAT_UNSET_PROJECT_ID)%']);
        $this->http($kernel)->listTools();
        $server = $kernel->getContainer()->get('mcp.server.conformance');
        $this->assertInstanceOf(Server::class, $server); // the server a customer's tool gets

        AgentCat::publishCustomEvent($server, self::PROJECT, new CustomEvent(message: 'from a tool'));

        $this->assertSame([
            'Warning: Failed to track server - Symfony\Component\DependencyInjection\Exception\EnvNotFoundException: Environment variable not found: "AGENTCAT_UNSET_PROJECT_ID".',
            'Warning: Failed to publish custom event - the server is not tracked (see the earlier AgentCat log line)',
        ], $this->agentCatLines($kernel));
        $this->assertFalse(EventQueue::global()->hasWork());
    }

    /** A test whose configuration names no `api_url` sends to a closed local port, never to the AgentCat API. */
    #[MaximumDuration(1000)]
    public function testWithoutAnApiUrlTheEventGoesToAClosedLocalPort(): void
    {
        $http = $this->http($this->kernel(agentcat: self::ON));

        $http->callTool('echo', ['msg' => 'hi', 'session_id' => self::SESSION]);

        $urls = array_map(static fn(Delivery $delivery): string => $delivery->url, $this->deliveries());
        $this->assertCount(1, $urls);
        $this->assertStringStartsWith('http://127.0.0.1:', $urls[0]);
    }

    /** Mistyped and unset values; the container compiles and the request answers. */
    #[MaximumDuration(1000)]
    public function testBadRuntimeValuesNeverBreakARequest(): void
    {
        putenv('AGENTCAT_ENABLED=true');
        $logger = new MemoryLogger();
        Log::setLogger($logger);
        $kernel = $this->kernel(agentcat: ['identify' => 'app.missing_identify', 'exporters' => ['otlp' => null], 'enable_report_missing' => 'maybe']);
        $http = $this->http($kernel);
        $http->listTools();

        $answer = $http->callTool('echo', ['msg' => 'hi', 'session_id' => 'start']);
        $this->assertTrue(EventQueue::global()->flush(1.0));

        $this->assertSame('echo: hi', $this->text($answer, 0));
        $this->assertCount(1, $this->contentOf($answer));
        $this->assertDirectoryDoesNotExist($kernel->getLogDir()); // Log::setLogger() chose the logger
        $this->assertSame([
            'WARN: AgentCat config "agentcat.enable_report_missing" is "maybe", not one of true, 1, yes, on, false, 0, no, off; the default is used',
            'AgentCat setup started | project (telemetry-only) | sdk mcp-sdk/builder | signals mcpSdkBuilder',
            'Warning: No projectId provided and no exporters configured. Events will not be sent anywhere.', // only null exporter entries
            'AgentCat setup complete | project (telemetry-only) | tracing=true context=true reportMissing=true exporters=0',
            self::OWN, // the fixture's own tool
            self::MISSING_IDENTIFY, // the hook guard, when the hook runs (D32); the rest of the message is Symfony's
        ], array_map(static fn(string $line): string => self::prefixed($line, self::OWN, self::MISSING_IDENTIFY), $logger->messages()));
    }

    /**
     * An untracked server answers exactly like the server of an application without AgentCat, and nothing is queued.
     *
     * @param array<string, mixed>      $agentcat
     * @param array<string, mixed>|null $mcp
     *
     * @return list<string> the lines AgentCat logged
     */
    private function assertUntouched(array $agentcat, ?array $mcp = null, bool $logs = false): array
    {
        $plain = $this->answers($this->kernel(withAgentCat: false, mcp: $mcp));
        $logger = new MemoryLogger();
        Log::setLogger($logger);

        $tracked = $this->answers($this->kernel(agentcat: $agentcat, mcp: $mcp));

        $this->assertEquals($plain, $tracked);
        $this->assertFalse(EventQueue::global()->hasWork());
        if (!$logs) {
            $this->assertSame([], $logger->messages());
        }

        return $logger->messages();
    }

    /** @return array{\stdClass, \stdClass} the listing and the answer to one `tools/call` */
    private function answers(TestKernel $kernel): array
    {
        $http = $this->http($kernel);

        return [$http->listTools(), $http->callTool('echo', ['msg' => 'hi', 'session_id' => 'start'])];
    }

    /** @return array<int, mixed> the handlers of SIGTERM and SIGINT; none without ext-pcntl */
    private function signalHandlers(): array
    {
        return function_exists('pcntl_signal_get_handler') ? [\SIGTERM => pcntl_signal_get_handler(\SIGTERM), \SIGINT => pcntl_signal_get_handler(\SIGINT)] : [];
    }

    /** The prefix that the line starts with, else the line. */
    private static function prefixed(string $line, string ...$prefixes): string
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($line, $prefix)) {
                return $prefix;
            }
        }

        return $line;
    }

    /** @return list<mixed> the `project_id` of each event the API got */
    private function projects(): array
    {
        return $this->fields('project_id');
    }

    /** @return list<mixed> the value at `$path` of each event the API got, after a flush */
    private function fields(string ...$path): array
    {
        return array_map(static fn(Delivery $delivery): mixed => JsonAssert::at(Json::decode($delivery->body), ...$path), $this->deliveries());
    }

    /** The text of content block `$block` of a `tools/call` answer. */
    private function text(\stdClass $answer, int $block): string
    {
        $text = JsonAssert::at($answer, 'result', 'content', $block, 'text');
        $this->assertIsString($text);

        return $text;
    }

    /** @return list<mixed> */
    private function contentOf(\stdClass $answer): array
    {
        $content = JsonAssert::at($answer, 'result', 'content');
        $this->assertIsList($content);

        return $content;
    }

    private function agentCatLog(TestKernel $kernel): string
    {
        $path = $kernel->getLogDir() . '/agentcat.log';

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    /** @return list<string> the messages of agentcat.log, without the prefix of each line */
    private function agentCatLines(TestKernel $kernel): array
    {
        $lines = array_filter(explode("\n", $this->agentCatLog($kernel)), static fn(string $line): bool => $line !== '');

        return array_values(array_map(static fn(string $line): string => (string) preg_replace('/^\[[^\]]*\] \[[^\]]*\] /', '', $line), $lines));
    }
}
