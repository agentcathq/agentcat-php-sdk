<?php

declare(strict_types=1);

namespace AgentCat\Symfony\Internal;

/**
 * Resolves exclusions and project keys against the names tagged by symfony/mcp-bundle. Older releases normalize
 * `my-server` to `my_server`, unless the key holds an underscore or its other spelling is a key too. Newer releases
 * keep hyphens. An exact server name takes precedence over the normalized spelling.
 *
 * @internal
 */
final class ServerNames
{
    /**
     * @param array<mixed> $names   the names in `exclude_servers`; an entry that is no string names nothing
     * @param list<string> $servers the name of every server, as symfony/mcp-bundle tags its builder
     */
    public static function excluded(string $server, array $names, array $servers): bool
    {
        foreach ($names as $name) {
            if (is_string($name) && self::server($name, $servers) === $server) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, ?string> $projects
     * @param list<string>             $servers
     */
    public static function project(string $server, array $projects, array $servers): ?string
    {
        if (array_key_exists($server, $projects)) {
            return $projects[$server];
        }
        foreach ($projects as $name => $project) {
            if (is_string($name) && self::server($name, $servers) === $server) {
                return $project;
            }
        }

        return null;
    }

    /**
     * The server a name selects: the name itself when it is a server, or when symfony/config keeps it as written.
     *
     * @param list<string> $servers
     */
    private static function server(string $name, array $servers): string
    {
        if (in_array($name, $servers, true) || str_contains($name, '_')) {
            return $name;
        }

        return str_replace('-', '_', $name);
    }
}
