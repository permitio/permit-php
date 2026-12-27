<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\ConnectionException;
use Permit\Exception\FieldError;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\RateLimitedException;
use Permit\Exception\ServerException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnauthorizedException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Exception\ValidationException;
use Permit\Internal\Failures;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\Route;
use Permit\Secret;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FailuresTest extends TestCase
{
    private const string API = 'https://api.permit.io';
    private const string PDP = 'http://localhost:7766';
    private const string CLOUD_PDP = 'https://cloudpdp.api.permit.io';
    private const string KEY = 'key-0123456789';

    /** @return iterable<string, array{int, class-string<ApiException>}> */
    public static function statuses(): iterable
    {
        yield '400' => [400, ApiException::class];
        yield '401' => [401, UnauthorizedException::class];
        yield '403' => [403, ForbiddenException::class];
        yield '404' => [404, NotFoundException::class];
        yield '409' => [409, ConflictException::class];
        yield '418' => [418, ApiException::class];
        yield '422' => [422, ValidationException::class];
        yield '429' => [429, RateLimitedException::class];
        yield '499' => [499, ApiException::class];
        yield '500' => [500, ServerException::class];
        yield '501' => [501, ServerException::class];
        yield '599' => [599, ServerException::class];
        yield '600' => [600, ApiException::class];
    }

    /** @param class-string<ApiException> $class */
    #[Test]
    #[DataProvider('statuses')]
    public function hasAnExceptionForEachStatus(int $status, string $class): void
    {
        $failure = self::api()->refused(new Reply($status, [], '{}'));

        self::assertSame($class, $failure::class);
        self::assertSame("get_user: status {$status}", $failure->getMessage());
        self::assertSame('get_user', $failure->operation);
        self::assertSame($status, $failure->status);
        self::assertSame($status, $failure->getCode());
        self::assertNull($failure->getPrevious());
    }

    #[Test]
    public function saysWhatTheReplySays(): void
    {
        $failure = self::api()->refused(new Reply(
            409,
            ['x-request-id' => 'request-2'],
            '{"id":"request-1","error_code":"DUPLICATE_ENTITY","message":"It exists",'
                . '"title":"The title","additional_info":{"n":1}}',
        ));

        self::assertInstanceOf(ConflictException::class, $failure);
        self::assertSame('DUPLICATE_ENTITY', $failure->errorCode);
        self::assertSame('It exists', $failure->detail);
        self::assertSame('request-1', $failure->requestId);
        self::assertSame(['n' => 1], $failure->additionalInfo);
        self::assertSame(
            'get_user: status 409 DUPLICATE_ENTITY: It exists (request request-1)',
            $failure->getMessage(),
        );
    }

    #[Test]
    public function takesTheTitleAndTheHeaderIfThereIsNothingElse(): void
    {
        $failure = self::api()->refused(new Reply(
            400,
            ['x-request-id' => 'request-2'],
            '{"id":"  ","message":"","title":"The title"}',
        ));

        self::assertSame(
            'get_user: status 400: The title (request request-2)',
            $failure->getMessage(),
        );
    }

    #[Test]
    public function listsTheFields(): void
    {
        $failure = self::api()->refused(new Reply(422, [], (string) json_encode(['detail' => [
            ['loc' => ['body', 0, 'email'], 'msg' => 'not valid', 'type' => 'value_error'],
            ['msg' => 'too long'],
        ]])));

        self::assertInstanceOf(ValidationException::class, $failure);
        self::assertEquals([
            new FieldError('body.0.email', 'not valid', 'value_error'),
            new FieldError('', 'too long', null),
        ], $failure->errors);
        self::assertSame(
            'get_user: status 422: body.0.email: not valid; too long',
            $failure->getMessage(),
        );
    }

    #[Test]
    public function listsTenFieldsAfterTheMessage(): void
    {
        $errors = array_map(
            static fn(int $number): array => ['loc' => [$number], 'msg' => 'x'],
            range(1, 12),
        );
        $body = (string) json_encode([
            'message' => 'Not valid.',
            'detail' => $errors,
        ]);

        $failure = self::api()->refused(new Reply(422, [], $body));

        self::assertInstanceOf(ValidationException::class, $failure);
        self::assertCount(12, $failure->errors);
        self::assertSame(
            'Not valid. 1: x; 2: x; 3: x; 4: x; 5: x; 6: x; 7: x; 8: x; 9: x; 10: x; and 2 more',
            $failure->detail,
        );
    }

    #[Test]
    public function saysHowLongToWait(): void
    {
        $waits = [];
        foreach (['7', 'Thu, 01 Jan 1970 00:00:00 GMT', 'soon', null] as $header) {
            $headers = $header === null ? [] : ['retry-after' => $header];
            $failure = self::api()->refused(new Reply(429, $headers, '{}'));
            self::assertInstanceOf(RateLimitedException::class, $failure);
            $waits[] = $failure->retryAfter;
        }

        self::assertSame([7.0, 0.0, null, null], $waits);
    }

    #[Test]
    public function doesNotFollowARedirect(): void
    {
        $failure = self::api()->refused(new Reply(
            302,
            ['location' => 'https://private', 'x-request-id' => 'request-2'],
            '{"message":"private"}',
        ));

        self::assertInstanceOf(UnexpectedResponseException::class, $failure);
        self::assertSame(302, $failure->status);
        self::assertSame(302, $failure->getCode());
        self::assertSame('request-2', $failure->requestId);
        self::assertSame(
            'get_user: unexpected reply with status 302 from the Permit API at'
                . ' https://api.permit.io: a redirect, which the client does not follow',
            $failure->getMessage(),
        );
    }

    /** @return iterable<string, array{string, Route, Reply, string|null}> */
    public static function hints(): iterable
    {
        $get = self::route();
        $facts = $get->throughContainer();
        $all = Route::decision('check_in_all_tenants', '/allowed/all-tenants')->onlyInContainer();
        $container = 'Only the PDP container serves this call. The cloud PDP does not';
        $unknown = '{"detail":"Not Found"}';
        $path = ': Not Found. If the object exists, check the API URL: the API answers an unknown'
            . ' path like this too';

        yield 'an unknown path' => [self::API, $get, new Reply(404, [], $unknown), $path];
        yield 'an object of the API' => [self::API, $get, new Reply(404, [], '{}'), ''];
        yield 'an unknown path of a PDP' => [
            self::PDP,
            $get,
            new Reply(404, [], $unknown),
            ': Not Found',
        ];
        yield 'another status of the API' => [self::API, $get, new Reply(501, [], ''), ''];
        yield 'the key and the API' => [self::API, $get, new Reply(401, [], ''), ''];
        foreach ([401, 403] as $status) {
            yield "the key and a PDP, {$status}" => [
                self::PDP,
                $get,
                new Reply($status, [], ''),
                '. Check that the PDP runs with the same API key as this client',
            ];
            yield "the key and the cloud PDP, {$status}" => [
                self::CLOUD_PDP,
                $get,
                new Reply($status, [], ''),
                '. Check the API key',
            ];
        }
        yield 'a wait' => [
            self::PDP,
            $facts,
            new Reply(424, [], '{}'),
            '. Permit made the change, and it did not reach the PDP within the wait',
        ];
        foreach ([[404, " \n"], [405, '{}'], [501, '{}']] as [$status, $body]) {
            yield "the container only, {$status}" => [
                self::CLOUD_PDP,
                $facts,
                new Reply($status, [], $body),
                ". {$container}",
            ];
            $refusal = new Reply($status, [], $body);
            yield "any PDP, {$status}" => [self::CLOUD_PDP, $get, $refusal, ''];
        }
        yield 'no such object' => [self::PDP, $facts, new Reply(404, [], '{}'), ''];
        yield 'a long body' => [self::PDP, $facts, new Reply(404, [], '', cut: true), ''];
        yield 'all tenants' => [
            self::CLOUD_PDP,
            $all,
            new Reply(404, [], ''),
            ". {$container}. There, getUserPermissions without tenants returns the user's"
                . ' permissions in every tenant',
        ];
    }

    #[Test]
    #[DataProvider('hints')]
    public function saysWhatToCheck(string $url, Route $route, Reply $reply, string $hint): void
    {
        $failure = self::failures($url, Call::of($route, ...$route->placeholders()))
            ->refused($reply);

        self::assertSame(
            "{$route->operation}: status {$reply->status}{$hint}",
            $failure->getMessage(),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function servers(): iterable
    {
        yield 'the API' => [
            self::API,
            'the Permit API at https://api.permit.io%s'
                . ' Check the API URL, and that this machine can reach it',
        ];
        yield 'a PDP on this machine' => [
            self::PDP,
            'the PDP at http://localhost:7766%s Check that the PDP is running, and that the PDP URL'
                . ' is right. Inside a container, localhost is that container and not its host',
        ];
        yield 'a PDP elsewhere' => [
            'http://pdp:7766/a',
            'the PDP at http://pdp:7766%s Check that the PDP is running, and that the PDP URL is'
                . ' right',
        ];
        yield 'the cloud PDP' => [
            self::CLOUD_PDP,
            'the PDP at https://cloudpdp.api.permit.io%s Check that this machine can reach it',
        ];
    }

    #[Test]
    #[DataProvider('servers')]
    public function namesTheServerThatDidNotReply(string $url, string $text): void
    {
        $failures = self::failures($url);

        $lost = $failures->noReply(new NoReply('not connected'), Deadline::after(1.0));
        $late = $failures->noReply(new NoReply('too late', timedOut: true), Deadline::after(1.5));

        self::assertSame(ConnectionException::class, $lost::class);
        self::assertSame(
            'get_user: no reply from ' . \sprintf($text, ' (not connected).'),
            $lost->getMessage(),
        );
        self::assertSame(TimeoutException::class, $late::class);
        self::assertSame(
            'get_user: no complete reply from ' . \sprintf($text, ' within 1500 ms.'),
            $late->getMessage(),
        );
        self::assertSame([0, 0], [$lost->getCode(), $late->getCode()]);
        self::assertNull($lost->getPrevious());
        self::assertNull($late->getPrevious());
    }

    #[Test]
    public function saysWhyAReplyIsOfNoUse(): void
    {
        $failure = self::failures(self::PDP)->unexpected(
            new Reply(200, ['x-request-id' => 'request-2'], 'private'),
            'the body is empty',
        );

        self::assertSame(200, $failure->status);
        self::assertSame('request-2', $failure->requestId);
        self::assertSame(
            'get_user: unexpected reply with status 200 from the PDP at http://localhost:7766:'
                . ' the body is empty',
            $failure->getMessage(),
        );
    }

    #[Test]
    public function showsNoCredential(): void
    {
        $call = Call::inScope(self::route(), 'ann')->withSecrets(['s3cret']);
        $failures = new Failures(Endpoint::api(self::API, new Secret(Values::SECRET)), $call);
        $both = Values::SECRET . ' s3cret';
        $body = (string) json_encode([
            'id' => "id {$both}",
            'error_code' => "code {$both}",
            'message' => "message {$both}",
            'additional_info' => [
                "name {$both}" => "text {$both}",
                'in' => [["text {$both}"], (object) ["text {$both}"]],
                'reports' => [['message' => $both, 'reference' => $both, 'code' => $both]],
            ],
        ]);
        $reply = new Reply(422, ['x-request-id' => $both, 'location' => $both], $body);
        $empty = new Reply(422, ['x-request-id' => $both], '');
        $moved = new Reply(302, ['x-request-id' => $both, 'location' => $both], $both);
        $lost = new NoReply("lost {$both}");

        $failure = $failures->refused($reply);
        self::assertInstanceOf(ValidationException::class, $failure);
        self::assertSame(
            'message [REDACTED] [REDACTED] [REDACTED] [REDACTED]: [REDACTED] [REDACTED]',
            $failure->detail,
        );
        self::assertEquals([
            'name [REDACTED] [REDACTED]' => 'text [REDACTED] [REDACTED]',
            'in' => [
                ['text [REDACTED] [REDACTED]'],
                (object) ['text [REDACTED] [REDACTED]'],
            ],
            'reports' => [[
                'message' => '[REDACTED] [REDACTED]',
                'reference' => '[REDACTED] [REDACTED]',
                'code' => '[REDACTED] [REDACTED]',
            ]],
        ], $failure->additionalInfo);
        $all = [
            static fn(): \Exception => $failures->refused($reply),
            static fn(): \Exception => $failures->refused($empty),
            static fn(): \Exception => $failures->refused($moved),
            static fn(): \Exception => $failures->unexpected($reply, "because of {$both}"),
            static fn(): \Exception => $failures->noReply($lost, Deadline::after(1.0)),
        ];
        foreach ($all as $make) {
            $text = Values::trace(static fn(): never => throw $make())
                . print_r(get_object_vars($make()), true);
            self::assertStringNotContainsString('CANARY', $text);
            self::assertStringNotContainsString('s3cret', $text);
        }
    }

    /** @return iterable<string, array{string, array<array-key, mixed>|null}> */
    public static function details(): iterable
    {
        yield 'a header' => [
            '{"headers":{"Authorization":"Basic YTpi","authorization":"Token abc.def"}}',
            ['headers' => ['Authorization' => '[REDACTED]', 'authorization' => '[REDACTED]']],
        ];
        yield 'a header with several values' => [
            '{"Proxy-Authorization":["Basic YTpi"]}',
            ['Proxy-Authorization' => '[REDACTED]'],
        ];
        yield 'a header with a colon' => [
            '{"authorization: ":{"value":"YTpi"}}',
            ['authorization:' => '[REDACTED]'],
        ];
        yield 'other names' => [
            '{"authorization_url":"https://a.example","authorizations":["a"],"12":"b"}',
            ['authorization_url' => 'https://a.example', 'authorizations' => ['a'], 12 => 'b'],
        ];
        yield 'a secret as a number' => [
            '{"input":12345678901,"in":[{"n":-12345678901}]}',
            ['input' => '[REDACTED]', 'in' => [['n' => '-[REDACTED]']]],
        ];
        yield 'a secret as a decimal' => [
            '{"a":12345678901.0,"b":1.2345678901e10,"c":12345678901.5}',
            ['a' => '[REDACTED]', 'b' => '[REDACTED]', 'c' => '[REDACTED].5'],
        ];
        yield 'a secret with a fraction' => ['{"a":0.12345678901}', ['a' => '0.[REDACTED]']];
        yield 'a secret as a name' => ['{"12345678901":"a"}', ['[REDACTED]' => 'a']];
        yield 'other numbers' => [
            '{"a":[0,-1,1234567890,2.5,-0.1,1e300],"b":true,"c":null}',
            ['a' => [0, -1, 1_234_567_890, 2.5, -0.1, 1e300], 'b' => true, 'c' => null],
        ];
        yield 'a number that PHP cannot hold' => ['{"a":1e999}', null];
    }

    /** @param array<array-key, mixed>|null $expected */
    #[Test]
    #[DataProvider('details')]
    public function cleansTheDetails(string $json, ?array $expected): void
    {
        $call = Call::inScope(self::route(), 'ann')->withSecrets(['12345678901']);
        $failure = self::failures(self::API, $call)
            ->refused(new Reply(400, [], "{\"additional_info\":{$json}}"));

        self::assertInstanceOf(ApiException::class, $failure);
        self::assertSame($expected, $failure->additionalInfo);
    }

    private static function api(): Failures
    {
        return self::failures(self::API);
    }

    private static function failures(string $url, ?Call $call = null): Failures
    {
        $key = new Secret(self::KEY);

        return new Failures(
            $url === self::API ? Endpoint::api($url, $key) : Endpoint::pdp($url, $key),
            $call ?? Call::inScope(self::route(), 'ann'),
        );
    }

    private static function route(): Route
    {
        return Route::get('get_user', '/v2/facts/{proj_id}/{env_id}/users/{user_id}');
    }
}
