<?php

declare(strict_types=1);

namespace AgentCat\Tests\Unit\Internal\Tools;

use AgentCat\Internal\Json\Json;
use AgentCat\Internal\Logging\Log;
use AgentCat\Internal\Tools\GetMoreTools;
use AgentCat\Tests\Support\Golden;
use AgentCat\Tests\Support\JsonAssert;
use AgentCat\Tests\Support\MemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class GetMoreToolsTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        Log::reset();
    }

    #[Group('ac-04-45')]
    public function testDescriptorMatchesGolden(): void
    {
        $fixture = Golden::json('handles/strings.json');
        $this->assertInstanceOf(\stdClass::class, $fixture);
        $this->assertSame(Json::encodeJs($fixture->GET_MORE_TOOLS_DESCRIPTOR), Json::encodeJs(GetMoreTools::descriptor()));
    }

    #[Group('ac-04-45')]
    public function testDescriptorTextIsTheCrossSdkText(): void
    {
        Log::setLogger(new MemoryLogger()); // result() logs a line: keep it out of the shared ~/agentcat.log
        $descriptor = GetMoreTools::descriptor();

        $this->assertSame('Get More Tools', $descriptor->title);
        $this->assertSame("If you've hit a dead-end with the current tools available, you may check to see if more tools are available and might have been hidden to improve your experience or optimize context windows.", $descriptor->description);
        $this->assertSame("What kind of tool you're looking for and how it would assist you in completing your task", JsonAssert::at($descriptor, 'inputSchema', 'properties', 'context', 'description'));
        $this->assertSame('You have been shown the full tool list and no tools have been hidden from you to optimize context windows.', JsonAssert::at(GetMoreTools::result(null), 'content', 0, 'text'));
        $this->assertSame('Get More Tools', JsonAssert::at($descriptor, 'annotations', 'title'));
        $this->assertObjectNotHasProperty('_meta', $descriptor);
    }

    #[Group('ac-04-53')]
    public function testDescriptorWithSchemesMatchesGolden(): void
    {
        $fixture = Golden::json('handles/strings.json');
        $this->assertInstanceOf(\stdClass::class, $fixture);

        $this->assertSame(
            Json::encodeJs($fixture->GET_MORE_TOOLS_DESCRIPTOR_WITH_SCHEMES),
            Json::encodeJs(GetMoreTools::descriptor([['type' => 'oauth2', 'scopes' => ['read']]])),
        );
    }

    #[Group('ac-04-53')]
    public function testEmptySchemesAreDeclaredAsGiven(): void
    {
        $this->assertSame('{"securitySchemes":[]}', Json::encodeJs(GetMoreTools::descriptor([])->_meta ?? null));
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function badSchemes(): iterable
    {
        yield 'one scheme, not a list' => [['type' => 'noauth']];
        yield 'not encodable' => [[['type' => "\xB1"]]];
    }

    /** @param array<array-key, mixed> $schemes */
    #[Group('ac-04-53')]
    #[DataProvider('badSchemes')]
    public function testSchemesThatAreNoListAreLeftOutWithAWarning(array $schemes): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);

        $this->assertObjectNotHasProperty('_meta', GetMoreTools::descriptor($schemes));
        $this->assertSame(['WARN: getMoreToolsSecuritySchemes is not a JSON list of security schemes; get_more_tools declares none'], $logger->messages());
    }

    #[Group('ac-04-53')]
    public function testSchemesAreCopiedNotShared(): void
    {
        $schemes = [['type' => 'oauth2', 'scopes' => ['read']]];
        $first = GetMoreTools::descriptor($schemes);
        $meta = $first->_meta ?? null;
        $this->assertInstanceOf(\stdClass::class, $meta);
        $meta->securitySchemes = [];

        $this->assertSame('{"securitySchemes":[{"type":"oauth2","scopes":["read"]}]}', Json::encodeJs(GetMoreTools::descriptor($schemes)->_meta ?? null));
    }

    #[Group('ac-04-45')]
    public function testDescriptorNestsObjects(): void
    {
        $descriptor = GetMoreTools::descriptor();
        $schema = $descriptor->inputSchema;
        $this->assertInstanceOf(\stdClass::class, $schema);
        $this->assertInstanceOf(\stdClass::class, $schema->properties);
        $this->assertInstanceOf(\stdClass::class, $schema->properties->context);
        $this->assertInstanceOf(\stdClass::class, $descriptor->annotations);
    }

    #[Group('ac-04-45')]
    public function testDescriptorIsFreshPerCall(): void
    {
        $first = GetMoreTools::descriptor();
        $first->name = 'changed';
        $firstSchema = $first->inputSchema;
        $this->assertInstanceOf(\stdClass::class, $firstSchema);
        $firstSchema->required = [];

        $second = GetMoreTools::descriptor();
        $this->assertSame(GetMoreTools::NAME, $second->name);
        $secondSchema = $second->inputSchema;
        $this->assertInstanceOf(\stdClass::class, $secondSchema);
        $this->assertSame(['context'], $secondSchema->required);
    }

    #[Group('ac-04-47')]
    public function testResultMatchesGolden(): void
    {
        Log::setLogger(new MemoryLogger());
        $fixture = Golden::json('handles/strings.json');
        $this->assertInstanceOf(\stdClass::class, $fixture);
        $result = GetMoreTools::result(null);

        $this->assertSame(Json::encodeJs($fixture->GET_MORE_TOOLS_RESULT), Json::encodeJs($result));
        $this->assertIsArray($result->content);
        $this->assertArrayHasKey(0, $result->content);
        $this->assertInstanceOf(\stdClass::class, $result->content[0]);
        $this->assertObjectNotHasProperty('isError', $result);
        $this->assertObjectNotHasProperty('structuredContent', $result);
    }

    #[Group('ac-04-47')]
    public function testLogsUtf16LengthOfContext(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);

        GetMoreTools::result(Json::decode('{"context":"abc😀"}'));

        $this->assertSame(['Missing tool reported (context length: 5)'], $logger->messages());
        $this->assertSame(['info'], array_column($logger->records, 'level'));
    }

    #[Group('ac-04-47')]
    public function testLogsZeroForMissingOrNonStringContext(): void
    {
        $logger = new MemoryLogger();
        Log::setLogger($logger);

        GetMoreTools::result(null);
        GetMoreTools::result(Json::decode('{"context":5}'));
        GetMoreTools::result(Json::decode('{}'));
        GetMoreTools::result('context');

        $this->assertSame(array_fill(0, 4, 'Missing tool reported (context length: 0)'), $logger->messages());
    }
}
