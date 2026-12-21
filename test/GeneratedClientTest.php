<?php

declare(strict_types=1);

namespace OpenAPI\Client\Test;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use OpenAPI\Client\ApiException;
use UnexpectedValueException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use OpenAPI\Client\Api\PDP\AuthorizationAPIApi;
use OpenAPI\Client\Api\UsersApi;
use OpenAPI\Client\Configuration;
use OpenAPI\Client\Model\PDP\AuthorizationResult;
use OpenAPI\Client\Model\PDP\Query;
use OpenAPI\Client\Model\PDP\ResourceV1;
use OpenAPI\Client\Model\UserCreate;
use OpenAPI\Client\Model\UserRead;
use OpenAPI\Client\ObjectSerializer;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class GeneratedClientTest extends TestCase
{
    public function testEveryGeneratedClassAndInterfaceAutoloads(): void
    {
        $root = dirname(__DIR__) . '/lib/';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        $checked = 0;
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root), -4);
            $class = 'OpenAPI\\Client\\' . str_replace('/', '\\', $relative);
            self::assertTrue(class_exists($class) || interface_exists($class), $class);
            ++$checked;
        }
        self::assertGreaterThan(200, $checked);
    }

    public function testGeneratedUsersApiSerializesAndParsesTheResponse(): void
    {
        $handler = new MockHandler([new Response(201, [], '{"key":"alice"}')]);
        $client = new Client(['handler' => HandlerStack::create($handler)]);
        $config = new Configuration();
        $config->setHost('https://api.example.org');
        $users = new UsersApi($client, $config);
        $result = $users->createUser('project', 'env', new UserCreate(['key' => 'alice']));
        self::assertInstanceOf(UserRead::class, $result);
        self::assertSame('alice', $result->getKey());

        $request = $handler->getLastRequest();
        self::assertNotNull($request);
        self::assertSame('/v2/facts/project/env/users', $request->getUri()->getPath());
        self::assertJsonStringEqualsJsonString('{"key":"alice"}', (string) $request->getBody());
    }

    public function testGeneratedPdpHandlesNestedModelsAndAsyncReplies(): void
    {
        $client = new Client([
            'handler' => MockHandler::createWithMiddleware([
                new Response(200, [], '{"allow":true}'),
            ]),
        ]);
        $pdp = new AuthorizationAPIApi($client);
        $query = ObjectSerializer::deserialize(
            '{"user":"alice","action":"read","resource":{"type":"document","tenant":"default"}}',
            '\\' . Query::class,
        );
        self::assertInstanceOf(Query::class, $query);
        self::assertInstanceOf(ResourceV1::class, $query->getResource());
        $result = $pdp->isAllowedAllowedPostAsync($query)->wait();
        self::assertInstanceOf(AuthorizationResult::class, $result);
        self::assertTrue($result->getAllow());
    }

    public function testGeneratedPdpRejectsStringDecision(): void
    {
        $client = new Client([
            'handler' => MockHandler::createWithMiddleware([
                new Response(200, [], '{"allow":"false"}'),
            ]),
        ]);
        $this->expectException(UnexpectedValueException::class);
        (new AuthorizationAPIApi($client))->isAllowedAllowedPost(new Query());
    }

    public function testAsyncTransportErrorsDoNotRequireAnHttpResponse(): void
    {
        $failure = new ConnectException('Connection lost', new Request('POST', '/allowed'));
        $client = new Client(['handler' => MockHandler::createWithMiddleware([$failure])]);
        $this->expectException(ConnectException::class);
        (new AuthorizationAPIApi($client))->isAllowedAllowedPostAsync(new Query())->wait();
    }

    public function testAsyncHttpErrorsPreserveStatus(): void
    {
        $client = new Client([
            'handler' => MockHandler::createWithMiddleware([new Response(403)]),
        ]);
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(403);
        (new UsersApi($client))->getUserAsync('project', 'env', 'alice')->wait();
    }
}
