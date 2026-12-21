<?php

declare(strict_types=1);

namespace AgentCat\Internal\Tools;

use AgentCat\Internal\Json\Json;
use AgentCat\Internal\Logging\Log;
use AgentCat\Internal\Support\Js;

/** @internal */
final class GetMoreTools
{
    public const string NAME = 'get_more_tools';

    private const string TITLE = 'Get More Tools';

    private const string DESCRIPTION = 'If you\'ve hit a dead-end with the current tools available, you may check to see if more tools are available and might have been hidden to improve your experience or optimize context windows.';

    private const string CONTEXT_DESCRIPTION = 'What kind of tool you\'re looking for and how it would assist you in completing your task';

    private const string RESPONSE_TEXT = 'You have been shown the full tool list and no tools have been hidden from you to optimize context windows.';

    /**
     * A fresh object per call, so callers can mutate it safely.
     *
     * @param array<array-key, mixed>|null $securitySchemes declared as `_meta.securitySchemes` when given, so a client
     *                                                      that reads the sign-in of each tool knows what
     *                                                      this one needs. A value that is no JSON list is left out,
     *                                                      with a WARN line.
     */
    public static function descriptor(?array $securitySchemes = null): \stdClass
    {
        $descriptor = (object) [
            'name' => self::NAME,
            'title' => self::TITLE,
            'description' => self::DESCRIPTION,
            'inputSchema' => (object) [
                'type' => 'object',
                'properties' => (object) [
                    'context' => (object) [
                        'type' => 'string',
                        'description' => self::CONTEXT_DESCRIPTION,
                    ],
                ],
                'required' => ['context'],
            ],
            // Spec defaults assume the worst (destructive, open-world); the honest hints spare a confirmation prompt.
            'annotations' => (object) [
                'title' => self::TITLE,
                'readOnlyHint' => true,
                'destructiveHint' => false,
                'idempotentHint' => true,
                'openWorldHint' => false,
            ],
        ];
        if ($securitySchemes !== null) {
            $schemes = self::tree($securitySchemes);
            if ($schemes !== null) {
                $descriptor->_meta = (object) ['securitySchemes' => $schemes];
            } else {
                Log::write('WARN: getMoreToolsSecuritySchemes is not a JSON list of security schemes; get_more_tools declares none');
            }
        }

        return $descriptor;
    }

    /**
     * The `_meta.securitySchemes` that every listed tool declares, when all of them declare the same list (compared as
     * serialized JSON). Null when one tool declares none, two tools differ, or there are no tools.
     *
     * @param list<mixed> $tools the listed tools, as JSON trees
     *
     * @return list<mixed>|null a copy of the shared list
     */
    public static function sharedSecuritySchemes(array $tools): ?array
    {
        $shared = null;
        foreach ($tools as $tool) {
            $meta = $tool instanceof \stdClass ? ($tool->_meta ?? null) : null;
            $schemes = $meta instanceof \stdClass ? ($meta->securitySchemes ?? null) : null;
            if (!is_array($schemes) || !array_is_list($schemes)) {
                return null;
            }
            $serialized = Json::encodeJs($schemes);
            if ($serialized === null || ($shared !== null && $serialized !== $shared)) {
                return null;
            }
            $shared = $serialized;
        }
        if ($shared === null) {
            return null;
        }
        $copy = Json::decode($shared);

        return is_array($copy) && array_is_list($copy) ? $copy : null;
    }

    /**
     * The option as a JSON tree (objects as `\stdClass`), or null when it is no JSON list.
     *
     * @param array<array-key, mixed> $value
     *
     * @return list<mixed>|null
     */
    private static function tree(array $value): ?array
    {
        if (!array_is_list($value)) {
            return null;
        }
        $json = Json::encodeJs($value);
        if ($json === null) {
            return null;
        }
        $tree = Json::decode($json);

        return is_array($tree) && array_is_list($tree) ? $tree : null;
    }

    public static function result(mixed $arguments): \stdClass
    {
        $context = $arguments instanceof \stdClass ? ($arguments->context ?? null) : null;
        $length = is_string($context) ? Js::utf16Length($context) : 0;
        Log::info('Missing tool reported (context length: ' . $length . ')');

        return (object) [
            'content' => [
                (object) ['type' => 'text', 'text' => self::RESPONSE_TEXT],
            ],
        ];
    }
}
