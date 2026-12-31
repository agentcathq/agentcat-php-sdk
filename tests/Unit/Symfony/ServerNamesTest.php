<?php

declare(strict_types=1);

namespace AgentCat\Tests\Unit\Symfony;

use AgentCat\Symfony\Internal\ServerNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServerNamesTest extends TestCase
{
    /** @return iterable<string, array{string, array<array-key, ?string>, list<string>, ?string}> */
    public static function projects(): iterable
    {
        yield 'legacy normalized name' => ['my_server', ['my-server' => 'proj_hyphen'], ['my_server'], 'proj_hyphen'];
        yield 'preserved hyphen' => ['my-server', ['my-server' => 'proj_hyphen'], ['my-server'], 'proj_hyphen'];
        yield 'distinct hyphen' => ['my-server', ['my-server' => 'proj_hyphen', 'my_server' => 'proj_underscore'], ['my-server', 'my_server'], 'proj_hyphen'];
        yield 'distinct underscore' => ['my_server', ['my-server' => 'proj_hyphen', 'my_server' => 'proj_underscore'], ['my-server', 'my_server'], 'proj_underscore'];
        yield 'no alias of a distinct server' => ['my_server', ['my-server' => 'proj_hyphen'], ['my-server', 'my_server'], null];
        yield 'exact null takes precedence' => ['my_server', ['my-server' => 'proj_hyphen', 'my_server' => null], ['my_server'], null];
        yield 'normalized null' => ['my_server', ['my-server' => null], ['my_server'], null];
        yield 'mixed separators stay exact' => ['my_server_two', ['my-server_two' => 'proj_mixed'], ['my_server_two'], null];
        yield 'unknown name' => ['main', ['other' => 'proj_other', 5 => 'proj_number'], ['main'], null];
    }

    /**
     * @param array<array-key, ?string> $projects
     * @param list<string>             $servers
     */
    #[DataProvider('projects')]
    public function testProjectsFollowTheTaggedServerNames(string $server, array $projects, array $servers, ?string $expected): void
    {
        $this->assertSame($expected, ServerNames::project($server, $projects, $servers));
    }
}
