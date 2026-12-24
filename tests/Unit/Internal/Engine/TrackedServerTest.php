<?php

declare(strict_types=1);

namespace AgentCat\Tests\Unit\Internal\Engine;

use AgentCat\Internal\Delivery\EventQueue;
use AgentCat\Internal\Engine\InjectedList;
use AgentCat\Internal\Engine\InjectionConfig;
use AgentCat\Internal\Engine\Publisher;
use AgentCat\Internal\Engine\TrackedServer;
use AgentCat\Options;
use AgentCat\Tests\Support\RecordingTransport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class TrackedServerTest extends TestCase
{
    public function testInjectionConfigCopiesTheListingOptions(): void
    {
        $options = new Options(
            enableReportMissing: false,
            enableTracing: false,
            enableToolCallContext: false,
            customContextDescription: 'why',
            enableAgentTracking: true,
        );

        $this->assertEquals(
            new InjectionConfig(false, false, false, 'why', true, false),
            (new TrackedServer('proj', $options, static fn(): array => [null, null], $this->publisher()))->injectionConfig(),
        );
    }

    public function testHookModeFollowsResolveSessionId(): void
    {
        $plain = new TrackedServer('', new Options(), static fn(): array => [null, null], $this->publisher());
        $hooked = new TrackedServer('', new Options(resolveSessionId: static fn(): ?string => null), static fn(): array => [null, null], $this->publisher());

        $this->assertFalse($plain->hookMode());
        $this->assertFalse($plain->injectionConfig()->hookMode);
        $this->assertTrue($hooked->hookMode());
        $this->assertTrue($hooked->injectionConfig()->hookMode);
    }

    public function testAdoptMergesEachPage(): void
    {
        $server = new TrackedServer('p', new Options(), static fn(): array => [null, null], $this->publisher());
        $this->assertNull($server->registry);

        $server->adopt(new InjectedList([], ['a' => [], 'b' => []]));
        $this->assertSame(['a' => [], 'b' => []], $server->registry);

        // D66 (B10 fixed): each page merges; TypeScript replaces the registry. A numeric name keeps its int key.
        $server->adopt(new InjectedList([], ['c' => ['x'], '7' => ['context']]));
        $this->assertSame(['a' => [], 'b' => [], 'c' => ['x'], 7 => ['context']], $server->registry);

        // A tool listed again replaces its entry.
        $server->adopt(new InjectedList([], ['b' => ['session_id']]));
        $this->assertSame(['a' => [], 'b' => ['session_id'], 'c' => ['x'], 7 => ['context']], $server->registry);
    }

    #[Group('ac-04-53')]
    public function testSecuritySchemesReachTheInjectionConfig(): void
    {
        $schemes = [['type' => 'oauth2', 'scopes' => ['read']]];
        $server = new TrackedServer('p', new Options(getMoreToolsSecuritySchemes: $schemes), static fn(): array => [null, null], $this->publisher());

        $this->assertSame($schemes, $server->injectionConfig()->getMoreToolsSecuritySchemes);
    }

    public function testServerInfoIsReadOnEveryCall(): void
    {
        $calls = 0;
        $server = new TrackedServer('p', new Options(), static function () use (&$calls): array {
            ++$calls;

            return $calls === 1 ? ['one', '1'] : ['two', null];
        }, $this->publisher());

        $this->assertSame(['one', '1'], $server->serverInfo());
        $this->assertSame(['two', null], $server->serverInfo());
        $this->assertSame('p', $server->projectId);
    }

    public function testThePublisherIsTheOwningClients(): void
    {
        $publisher = $this->publisher();

        $this->assertSame($publisher, (new TrackedServer('p', new Options(), static fn(): array => [null, null], $publisher))->publisher());
    }

    private function publisher(): Publisher
    {
        return new Publisher(new EventQueue(transport: new RecordingTransport()));
    }
}
