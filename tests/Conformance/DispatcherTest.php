<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

use Permit\LogEvent;
use Permit\Permit;
use Permit\Tests\Support\Unsupported;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The runner never ignores a part of a case that it does not know, and changes no value. */
final class DispatcherTest extends TestCase
{
    private Dispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new Dispatcher(
            ['api_key' => 'conformance-key-0123456789'],
            static function (LogEvent $event): void {},
        );
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function unknown(): iterable
    {
        yield 'a method' => ['users.rename', '{}', 'There is no operation users.rename.'];
        yield 'a part' => ['users.get', '{"path":{"user_id":"a"},"cookie":1}', '{"cookie":1}'];
        yield 'a key of the path' => [
            'users.get',
            '{"path":{"user_id":"a","tenant_id":"t"}}',
            '{"path":{"tenant_id":"t"}}',
        ];
        yield 'a name of the query' => [
            'users.list',
            '{"query":{"color":"red"}}',
            'UserFilter has no parameter for color.',
        ];
        yield 'a filter of a method without filters' => [
            'users.get',
            '{"path":{"user_id":"a"},"query":{"role":"r"}}',
            '{"query":{"role":"r"}}',
        ];
        yield 'a field of the body' => [
            'permit.check',
            '{"body":{"user":"a","action":"b","resource":"c","when":"now"}}',
            '{"body":{"when":"now"}}',
        ];
        yield 'a field of a user' => [
            'permit.check',
            '{"body":{"user":{"key":"a","age":1},"action":"b","resource":"c"}}',
            'CheckUser has no age.',
        ];
        yield 'an empty field with a null in it' => [
            'users.get',
            '{"path":{"user_id":"a"},"body":{"x":null}}',
            '{"body":{"x":null}}',
        ];
        yield 'a mark' => ['users.get', '{"path":{"user_id":{"$text":"a"}}}', 'no mark $text.'];
        yield 'an object as a mark' => [
            'users.get',
            '{"path":{"user_id":{"$text":{"a":1}}}}',
            'The mark $text has no text.',
        ];
        yield 'data that is no object' => [
            'users.get',
            '{"path":{"user_id":{"$data":"a"}}}',
            'The mark $data has no object.',
        ];
        yield 'a secret' => ['users.get', '{"path":{"user_id":{"$secret":"x"}}}', 'no secret x.'];
    }

    #[Test]
    #[DataProvider('unknown')]
    public function refusesWhatItDoesNotKnow(string $do, string $args, string $problem): void
    {
        $this->expectException(BadCase::class);
        $this->expectExceptionMessage($problem);

        $this->dispatcher->dispatch($this->client(), $do, self::object($args));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unknownSettings(): iterable
    {
        yield 'a setting' => ['{"color":"red"}', 'There is no setting color.'];
        yield 'a setting of a copy only' => ['{"wait":1}', 'There is no setting wait.'];
        yield 'a field of the scope' => [
            '{"scope":{"project":"p","tenant":"t"}}',
            'other fields than project, environment.',
        ];
        yield 'a field of the retries' => [
            '{"retry":{"attempts":1,"backoff_ms":1,"jitter":true}}',
            'other fields than attempts, backoff_ms.',
        ];
        yield 'seconds with a fraction' => ['{"timeout_ms":1.5}', 'no whole number'];
    }

    #[Test]
    #[DataProvider('unknownSettings')]
    public function refusesASettingThatItDoesNotKnow(string $settings, string $problem): void
    {
        $this->expectException(BadCase::class);
        $this->expectExceptionMessage($problem);

        $this->dispatcher->open(self::object($settings));
    }

    #[Test]
    public function opensAClientWithTheCertificatesOfAFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('caFile is not a file that this process can read.');

        $this->dispatcher->open(self::object(
            '{"api_key":{"$secret":"api_key"},"ca_file":"/no/such/file.pem"}',
        ));
    }

    /** The names in it are names, also those that look like a mark. Its values can have marks. */
    #[Test]
    public function readsAnObjectThatLooksLikeAMark(): void
    {
        $given = self::object(
            '{"a":{"$data":{"$int":"x"}},"b":[{"$data":{"$secret":{"$int":"7"},"c":null}}]}',
        );

        self::assertEquals(
            (object) [
                'a' => (object) ['$int' => 'x'],
                'b' => [(object) ['$secret' => 7, 'c' => null]],
            ],
            Marks::read($given, []),
        );
    }

    #[Test]
    public function refusesACopyThatAClientDoesNotHave(): void
    {
        $this->expectException(BadCase::class);
        $this->expectExceptionMessage('A client has no copy with another retry.');

        $this->dispatcher->derive($this->client(), self::object('{"retry":false}'));
    }

    #[Test]
    public function refusesACaseWithAnUnknownKey(): void
    {
        $this->expectException(BadCase::class);
        $this->expectExceptionMessage('A case has an unknown key: pause.');

        new WireCase(self::object('{"id":"a","do":"users.get","args":{},"pause":1}'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function notInPhp(): iterable
    {
        yield 'null for a text' => ['users.get', '{"path":{"user_id":null}}', 'typed'];
        yield 'a number for a text' => ['users.get', '{"path":{"user_id":7}}', 'typed'];
        yield 'null in a filter' => ['users.list', '{"query":{"role":null}}', 'typed'];
        yield 'a wide integer' => [
            'users.get',
            '{"path":{"user_id":{"$int":"9223372036854775808"}}}',
            'wide_integers',
        ];
    }

    #[Test]
    #[DataProvider('notInPhp')]
    public function namesTheReasonIfPhpHasNoSuchCall(string $do, string $args, string $why): void
    {
        $this->expectException(Unsupported::class);
        $this->expectExceptionMessage($why);

        $this->dispatcher->dispatch($this->client(), $do, self::object($args));
    }

    /** Returns a client that reaches no server. */
    private function client(): Permit
    {
        return $this->dispatcher->open(self::object(
            '{"api_key":{"$secret":"api_key"},"api_url":"http://127.0.0.1:1",'
            . '"pdp_url":"http://127.0.0.1:1","retry":false,"scope":{"project":"p"}}',
        ));
    }

    private static function object(string $json): \stdClass
    {
        $value = json_decode($json, false, 512, JSON_THROW_ON_ERROR);

        return $value instanceof \stdClass ? $value : self::fail('This is no object.');
    }
}
