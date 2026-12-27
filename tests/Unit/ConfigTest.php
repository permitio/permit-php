<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\ClientOptions;
use Permit\Internal\Config;
use Permit\Scope;
use Permit\SyncPolicy;
use Permit\SyncWait;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private const array VARIABLES = [
        'PERMIT_API_KEY' => 'key-of-variable',
        'PERMIT_API_URL' => 'https://api.variable',
        'PERMIT_PDP_URL' => 'https://pdp.variable',
    ];

    #[Test]
    public function hasDefaults(): void
    {
        $config = self::config(apiKey: 'key');

        self::assertSame('https://api.permit.io', $config->api->url);
        self::assertFalse($config->api->isPdp);
        self::assertSame('http://localhost:7766', $config->pdp->url);
        self::assertTrue($config->pdp->isPdp);
        self::assertSame([30.0, 30.0], [$config->apiTimeout, $config->pdpTimeout]);
        self::assertFalse($config->otherScope);
        self::assertSame('default', $config->options->defaultTenant);
        self::assertSame([], $config->warnings());
    }

    #[Test]
    public function readsTheVariables(): void
    {
        $config = self::config(variables: self::VARIABLES);

        self::assertSame('https://api.variable', $config->api->url);
        self::assertSame('https://pdp.variable', $config->pdp->url);
        self::assertSame('key [REDACTED]', $config->api->redactor->clean('key key-of-variable'));
        self::assertSame('key [REDACTED]', $config->pdp->redactor->clean('key key-of-variable'));
    }

    #[Test]
    public function prefersAValueInCode(): void
    {
        $config = self::config(
            apiKey: 'key-in-code',
            pdpUrl: 'https://pdp.code',
            apiUrl: 'https://api.code',
            variables: self::VARIABLES,
        );

        self::assertSame('https://api.code', $config->api->url);
        self::assertSame('https://pdp.code', $config->pdp->url);
        self::assertSame('[REDACTED]', $config->api->redactor->clean('key-in-code'));
    }

    #[Test]
    public function takesAnEmptyVariableAsNotSet(): void
    {
        $config = self::config(
            apiKey: 'key',
            variables: ['PERMIT_API_URL' => '', 'PERMIT_PDP_URL' => ''],
        );

        self::assertSame('https://api.permit.io', $config->api->url);
        self::assertSame('http://localhost:7766', $config->pdp->url);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function noKeys(): iterable
    {
        yield 'no variable' => [[]];
        yield 'an empty variable' => [['PERMIT_API_KEY' => '']];
    }

    /** @param array<string, string> $variables */
    #[Test]
    #[DataProvider('noKeys')]
    public function needsAnApiKey(array $variables): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'There is no API key. Pass apiKey, or set PERMIT_API_KEY.',
        ));

        self::config(variables: $variables);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedKeys(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => [' '];
        yield 'a space inside' => ['hidden key'];
        yield 'a space at the end' => ['hidden '];
        yield 'a line break' => ["hidden\nkey"];
        yield 'a line break at the end' => ["hidden\n"];
        yield 'a character that is not ASCII' => ['hidden-é'];
        yield 'a delete character' => ["hidden\x7F"];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatNoHeaderHolds(#[\SensitiveParameter] string $key): void
    {
        $text = Values::trace(static fn() => self::config(apiKey: $key));
        self::assertStringContainsString('apiKey is empty, or has a character that', $text);
        self::assertStringNotContainsString('hidden', $text);

        if ($key !== '') {
            $variables = ['PERMIT_API_KEY' => $key];
            $text = Values::trace(static fn() => self::config(variables: $variables));
            self::assertStringContainsString('PERMIT_API_KEY is empty, or has', $text);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function urls(): iterable
    {
        yield 'a host' => ['https://api.example.com', 'https://api.example.com'];
        yield 'a slash at the end' => ['https://api.example.com/', 'https://api.example.com'];
        yield 'slashes at the end' => ['http://pdp:80/a//', 'http://pdp:80/a'];
        yield 'a path' => ['http://pdp:65535/a/b-c_d.e~f/%20', 'http://pdp:65535/a/b-c_d.e~f/%20'];
        yield 'an IPv6 address' => ['http://[::1]:7766', 'http://[::1]:7766'];
        yield 'an IPv4 address' => ['http://127.0.0.1:1', 'http://127.0.0.1:1'];
        yield 'a host with an underscore' => ['http://my_pdp', 'http://my_pdp'];
        yield 'capital letters' => ['HTTPS://API.example.com', 'HTTPS://API.example.com'];
    }

    #[Test]
    #[DataProvider('urls')]
    public function takesAUrl(string $url, string $expected): void
    {
        $config = self::config(apiKey: 'key', pdpUrl: $url, apiUrl: $url);

        self::assertSame($expected, $config->api->url);
        self::assertSame($expected, $config->pdp->url);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedUrls(): iterable
    {
        yield 'nothing' => [''];
        yield 'only slashes' => ['//'];
        yield 'no scheme' => ['hidden.example.com'];
        yield 'no scheme but slashes' => ['//hidden.example.com'];
        yield 'another scheme' => ['ftp://hidden.example.com'];
        yield 'no host' => ['http://'];
        yield 'no host but a path' => ['http:///hidden'];
        yield 'no host but a port' => ['http://:80'];
        yield 'a user' => ['https://hidden@example.com'];
        yield 'a user and a password' => ['https://user:hidden@example.com'];
        yield 'a query' => ['https://example.com?token=hidden'];
        yield 'an empty query' => ['https://example.com/hidden?'];
        yield 'a fragment' => ['https://example.com#hidden'];
        yield 'port zero' => ['http://localhost:0'];
        yield 'a port that is too large' => ['http://localhost:65536'];
        yield 'a very large port' => ['http://localhost:4294967376'];
        yield 'a port that is no number' => ['http://localhost:hidden'];
        yield 'an empty part' => ['https://example.com/a//hidden'];
        yield 'a dot' => ['https://example.com/./hidden'];
        yield 'two dots' => ['https://example.com/hidden/..'];
        yield 'escaped dots' => ['https://example.com/hidden/%2e%2E/b'];
        yield 'an escape that is none' => ['https://example.com/hidden%2'];
        yield 'a space at the start' => [' https://hidden.example.com'];
        yield 'a space at the end' => ['https://hidden.example.com '];
        yield 'a space inside' => ['https://example.com/hidden b'];
        yield 'a line break at the end' => ["https://hidden.example.com\n"];
        yield 'a backslash' => ['https://example.com\hidden'];
        yield 'a character that is not ASCII' => ['https://hidden.exämple.com'];
        yield 'invalid UTF-8' => ["https://hidden.ex\xFFmple.com"];
    }

    #[Test]
    #[DataProvider('refusedUrls')]
    public function refusesAnotherUrl(#[\SensitiveParameter] string $url): void
    {
        $refused = [
            'apiUrl' => static fn() => self::config(apiKey: 'key', apiUrl: $url),
            'pdpUrl' => static fn() => self::config(apiKey: 'key', pdpUrl: $url),
        ];
        if ($url !== '') {
            $refused['PERMIT_API_URL'] = static fn() => self::config(
                apiKey: 'key',
                variables: ['PERMIT_API_URL' => $url],
            );
            $refused['PERMIT_PDP_URL'] = static fn() => self::config(
                apiKey: 'key',
                variables: ['PERMIT_PDP_URL' => $url],
            );
        }
        foreach ($refused as $name => $make) {
            $text = Values::trace($make);
            self::assertStringContainsString(
                "InvalidArgumentException: {$name} is not a URL that this client can use. It needs",
                $text,
            );
            self::assertStringNotContainsString('hidden', $text);
        }
    }

    #[Test]
    public function takesTimeLimits(): void
    {
        $limits = static function (ClientOptions $options): array {
            $config = self::config(apiKey: 'key', options: $options);

            return [$config->apiTimeout, $config->pdpTimeout];
        };

        self::assertSame([5.0, 5.0], $limits(new ClientOptions(timeout: 5.0)));
        self::assertSame([1.0, 5.0], $limits(new ClientOptions(timeout: 5.0, apiTimeout: 1.0)));
        self::assertSame([5.0, 0.5], $limits(new ClientOptions(timeout: 5.0, pdpTimeout: 0.5)));
        self::assertSame(
            [365 * 86_400.0, 0.001],
            $limits(new ClientOptions(apiTimeout: 1e300, pdpTimeout: 0.001)),
        );
    }

    #[Test]
    public function changesTheTimeLimits(): void
    {
        $config = self::config(apiKey: 'key', options: new ClientOptions(5.0, 6.0, 7.0));

        $changed = $config->withTimeout(2.0);

        self::assertSame([2.0, 2.0], [$changed->apiTimeout, $changed->pdpTimeout]);
        self::assertSame([6.0, 7.0], [$config->apiTimeout, $config->pdpTimeout]);
        self::assertSame(365 * 86_400.0, $config->withTimeout(PHP_FLOAT_MAX)->apiTimeout);
        self::assertFalse($changed->otherScope);
        self::assertTrue($changed->forOtherScope()->otherScope);
        self::assertTrue($changed->forOtherScope()->withTimeout(1.0)->otherScope);
        self::assertSame(2.0, $changed->forOtherScope()->apiTimeout);
        self::assertSame(2.0, $changed->forOtherScope()->pdpTimeout);
    }

    /** @return iterable<string, array{ClientOptions, string}> */
    public static function refusedOptions(): iterable
    {
        $limit = 'is not a finite number above 0.';
        foreach (['0' => 0.0, '-1' => -1.0, 'INF' => INF, 'NAN' => NAN] as $name => $seconds) {
            yield "timeout {$name}" => [
                new ClientOptions(timeout: $seconds),
                "timeout {$limit}",
            ];
            yield "apiTimeout {$name}" => [
                new ClientOptions(apiTimeout: $seconds),
                "apiTimeout {$limit}",
            ];
            yield "pdpTimeout {$name}" => [
                new ClientOptions(pdpTimeout: $seconds),
                "pdpTimeout {$limit}",
            ];
        }
        yield 'timeout, although both others are set' => [
            new ClientOptions(0.0, 1.0, 1.0),
            'timeout is not a finite number above 0.',
        ];
        yield 'a scope without a project' => [
            new ClientOptions(scope: new Scope(null, 'e')),
            'scope has no project.',
        ];
        yield 'a wait without the PDP' => [
            new ClientOptions(waitForSync: new SyncWait(1.0)),
            'waitForSync needs factsViaPdp, because only the PDP container waits.',
        ];
        yield 'a blank tenant' => [
            new ClientOptions(defaultTenant: ' '),
            'defaultTenant is blank.',
        ];
        yield 'a CA file that is not there' => [
            new ClientOptions(caFile: __DIR__ . '/missing.pem'),
            'caFile is not a file that this process can read.',
        ];
        yield 'a CA file that is a folder' => [
            new ClientOptions(caFile: __DIR__),
            'caFile is not a file that this process can read.',
        ];
        yield 'an empty CA file name' => [
            new ClientOptions(caFile: ''),
            'caFile is not a file that this process can read.',
        ];
        yield 'a context that is a list' => [
            // @phpstan-ignore argument.type (PHP does not check the type of a name)
            new ClientOptions(context: ['a']),
            'context is a list. Give each value a name.',
        ];
        yield 'a context that JSON has no form for' => [
            new ClientOptions(context: ['a' => ['b' => NAN]]),
            'context.a.b is not a finite number.',
        ];
    }

    #[Test]
    #[DataProvider('refusedOptions')]
    public function refusesAnotherOption(ClientOptions $options, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        self::config(apiKey: 'key', options: $options);
    }

    #[Test]
    public function takesTheOtherOptions(): void
    {
        $options = new ClientOptions(
            scope: new Scope('p'),
            factsViaPdp: true,
            waitForSync: new SyncWait(0.0, SyncPolicy::Fail),
            defaultTenant: null,
            context: ['a' => 1e300],
            caFile: __FILE__,
        );

        self::assertSame($options, self::config(apiKey: 'key', options: $options)->options);
    }

    /** @return iterable<string, array{float}> */
    public static function refusedWaits(): iterable
    {
        yield 'below zero' => [-0.1];
        yield 'endless' => [INF];
        yield 'no number' => [NAN];
    }

    #[Test]
    #[DataProvider('refusedWaits')]
    public function refusesAWait(float $seconds): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'The seconds of a wait for the sync are below 0, or not a finite number.',
        ));

        new SyncWait($seconds);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function plainUrls(): iterable
    {
        yield 'https' => ['https://api.example.com', false];
        yield 'http' => ['http://api.example.com:8000/a', true];
        yield 'capital letters' => ['HTTP://api.example.com:8000', true];
        yield 'this machine' => ['http://localhost:8000', false];
        yield 'this machine by its address' => ['http://127.0.0.1:8000', false];
    }

    #[Test]
    #[DataProvider('plainUrls')]
    public function warnsAboutAnApiWithoutEncryption(string $url, bool $warns): void
    {
        self::assertSame(
            $warns
                ? ['The API URL http://api.example.com:8000 uses http, so the API key is sent'
                    . ' without encryption.']
                : [],
            self::config(apiKey: 'key', pdpUrl: $url, apiUrl: $url)->warnings(),
        );
    }

    #[Test]
    public function warnsAboutFactsThroughTheCloudPdp(): void
    {
        $warnings = static fn(string $url, bool $factsViaPdp): array => self::config(
            apiKey: 'key',
            pdpUrl: $url,
            options: new ClientOptions(factsViaPdp: $factsViaPdp),
        )->warnings();

        self::assertSame([], $warnings('https://cloudpdp.api.permit.io', false));
        self::assertSame([], $warnings('https://pdp.example.com', true));
        self::assertSame(
            ['Facts go through the PDP, and the cloud PDP does not serve them. Use the URL of a PDP'
                . ' container.'],
            $warnings('https://cloudpdp.api.permit.io', true),
        );
    }

    /** @param array<string, string> $variables */
    private static function config(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        #[\SensitiveParameter]
        ?string $pdpUrl = null,
        #[\SensitiveParameter]
        ?string $apiUrl = null,
        ClientOptions $options = new ClientOptions(),
        #[\SensitiveParameter]
        array $variables = [],
    ): Config {
        return Config::of(
            $apiKey,
            $pdpUrl,
            $apiUrl,
            $options,
            static fn(string $name): string|false => $variables[$name] ?? false,
        );
    }
}
