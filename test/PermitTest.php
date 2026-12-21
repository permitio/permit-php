<?php

declare(strict_types=1);

namespace OpenAPI\Client\Test;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use OpenAPI\Client\Permit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

final class PermitTest extends TestCase
{
    public function testCheckSendsTenantAndUsesExplicitDecision(): void
    {
        $handler = new MockHandler([
            new Response(200, [], '{"allow":true}'),
            new Response(200, [], '{"allow":false}'),
        ]);
        $client = new Client(['handler' => HandlerStack::create($handler)]);
        $key = bin2hex(random_bytes(16));
        $permit = new Permit($key, 'http://127.0.0.1:7766/', $client);

        self::assertTrue($permit->check('alice', 'read', 'document', 'acme'));
        $request = $handler->getLastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('http://127.0.0.1:7766/allowed', (string) $request->getUri());
        self::assertSame('Bearer ' . $key, $request->getHeaderLine('Authorization'));
        self::assertSame('php', $request->getHeaderLine('x-permit-sdk-language'));
        self::assertJsonStringEqualsJsonString(
            '{"user":{"key":"alice"},"action":"read",'
            . '"resource":{"type":"document","tenant":"acme"}}',
            (string) $request->getBody(),
        );

        self::assertFalse($permit->check('alice', 'delete', 'document'));
        $request = $handler->getLastRequest();
        self::assertNotNull($request);
        self::assertStringContainsString('"tenant":"default"', (string) $request->getBody());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidDecisions(): iterable
    {
        yield 'malformed JSON' => ['{'];
        yield 'missing decision' => ['{}'];
        yield 'missing body' => [''];
        yield 'wrong field' => ['{"result":true}'];
        yield 'null' => ['{"allow":null}'];
        yield 'truthy string' => ['{"allow":"false"}'];
        yield 'integer' => ['{"allow":1}'];
    }

    #[DataProvider('invalidDecisions')]
    public function testMalformedDecisionsCannotGrantAccess(string $body): void
    {
        $client = new Client([
            'handler' => MockHandler::createWithMiddleware([new Response(200, [], $body)]),
        ]);
        $permit = new Permit('test', client: $client);
        $this->expectException(UnexpectedValueException::class);
        $permit->check('alice', 'read', 'document');
    }

    public function testRedirectDoesNotForwardCredentials(): void
    {
        $handler = new MockHandler([
            new Response(307, ['Location' => 'https://other.example.org/'], '{"allow":true}'),
        ]);
        $client = new Client(['handler' => HandlerStack::create($handler)]);
        $permit = new Permit('test', client: $client);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 307');
        $permit->check('alice', 'read', 'document');
    }

    public function testTransportFailureIsReportedWithoutResponseData(): void
    {
        $failure = new ConnectException('private details', new Request('POST', '/allowed'));
        $client = new Client(['handler' => MockHandler::createWithMiddleware([$failure])]);
        $permit = new Permit('test', client: $client);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Could not reach the policy decision point.');
        $permit->check('alice', 'read', 'document');
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidConfiguration(): iterable
    {
        yield 'empty key' => ['', 'https://pdp.example.org'];
        yield 'header injection' => ["bad\nkey", 'https://pdp.example.org'];
        yield 'unencrypted' => ['test', 'http://pdp.example.org'];
        yield 'URL credentials' => ['test', 'https://user@pdp.example.org'];
        yield 'query' => ['test', 'https://pdp.example.org?key=bad'];
        yield 'fragment' => ['test', 'https://pdp.example.org/#fragment'];
        yield 'no host' => ['test', '/allowed'];
    }

    #[DataProvider('invalidConfiguration')]
    public function testInvalidConfigurationIsRejected(string $token, string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Permit($token, $url);
    }

    public function testRejectsEmptyIdentifiersBeforeSending(): void
    {
        $permit = new Permit('test');
        $this->expectException(InvalidArgumentException::class);
        $permit->check('alice', ' ', 'document');
    }

    public function testRejectsInvalidUtf8BeforeSending(): void
    {
        $permit = new Permit('test');
        $this->expectException(InvalidArgumentException::class);
        $permit->check("\xff", 'read', 'document');
    }
}
