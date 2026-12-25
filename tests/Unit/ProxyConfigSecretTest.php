<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\Json\Decode;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Write;
use Permit\Model\AuthMechanism;
use Permit\ProxyConfigSecret;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProxyConfigSecretTest extends TestCase
{
    /** @return iterable<string, array{ProxyConfigSecret, string, list<string>}> */
    public static function credentials(): iterable
    {
        yield 'a token' => [ProxyConfigSecret::bearer('t0ken'), '"t0ken"', ['t0ken']];
        yield 'a user and a password' => [
            ProxyConfigSecret::basic('ann', 'pa:ss'),
            '"ann:pa:ss"',
            ['ann:pa:ss', 'pa:ss', base64_encode('ann:pa:ss')],
        ];
        yield 'headers' => [
            ProxyConfigSecret::headers(['X-Key' => 'k1', '7' => 'k2']),
            '{"X-Key":"k1","7":"k2"}',
            ['k1', 'k2'],
        ];
    }

    /** @param list<string> $secrets */
    #[Test]
    #[DataProvider('credentials')]
    public function isSentAndReadAsItIs(
        ProxyConfigSecret $secret,
        string $json,
        array $secrets,
    ): void {
        $read = ProxyConfigSecret::read(Decode::body($json), 'reply.secret');

        self::assertSame($json, Write::encode($secret, 'secret'));
        self::assertSame($json, Write::encode($read, 'secret'));
        self::assertTrue($secret->equals($read));
        self::assertSame($secrets, $secret->secrets());
        self::assertSame($secrets, $read->secrets());
    }

    #[Test]
    public function returnsTheCredentialOnlyIfItIsAsked(): void
    {
        $texts = [
            't0ken' => ProxyConfigSecret::bearer('t0ken'),
            'ann:pa:ss' => ProxyConfigSecret::basic('ann', 'pa:ss'),
            '********' => ProxyConfigSecret::read('********', 'reply'),
        ];
        foreach ($texts as $text => $secret) {
            self::assertSame($text, $secret->revealText());
            self::assertNull($secret->revealHeaders());
        }
        $headers = ProxyConfigSecret::headers(['X-Key' => 'k1', '7' => 'k2']);
        self::assertNull($headers->revealText());
        self::assertSame(['X-Key' => 'k1', 7 => 'k2'], $headers->revealHeaders());
    }

    #[Test]
    public function comparesTheCredentials(): void
    {
        $secret = ProxyConfigSecret::headers(['a' => '1e3', 'b' => 'x']);

        self::assertTrue($secret->equals(ProxyConfigSecret::headers(['b' => 'x', 'a' => '1e3'])));
        self::assertFalse($secret->equals(ProxyConfigSecret::headers(['b' => 'x', 'a' => '1000'])));
        self::assertFalse($secret->equals(ProxyConfigSecret::bearer('1e3')));
    }

    /** @return iterable<string, array{ProxyConfigSecret, AuthMechanism|null}> */
    public static function mechanisms(): iterable
    {
        yield 'a token' => [ProxyConfigSecret::bearer('t'), AuthMechanism::Bearer];
        yield 'a token with a colon' => [ProxyConfigSecret::bearer('t:u'), AuthMechanism::Bearer];
        yield 'a password' => [ProxyConfigSecret::basic('ann', 'p'), AuthMechanism::Basic];
        yield 'headers' => [ProxyConfigSecret::headers(['a' => 'b']), AuthMechanism::Headers];
        yield 'a text that was read' => [ProxyConfigSecret::read('ann:p', 'reply'), null];
        yield 'headers that were read' => [
            ProxyConfigSecret::read((object) ['a' => 'b'], 'reply'),
            AuthMechanism::Headers,
        ];
        yield 'a hidden credential' => [ProxyConfigSecret::read('********', 'reply'), null];
        yield 'a hidden credential that is given' => [ProxyConfigSecret::bearer('********'), null];
    }

    #[Test]
    #[DataProvider('mechanisms')]
    public function knowsTheMechanismThatItNeeds(
        ProxyConfigSecret $secret,
        ?AuthMechanism $mechanism,
    ): void {
        self::assertSame($mechanism, $secret->mechanism());
    }

    #[Test]
    public function comparesNoMechanism(): void
    {
        $read = ProxyConfigSecret::read('ann:p', 'reply');

        self::assertTrue($read->equals(ProxyConfigSecret::basic('ann', 'p')));
        self::assertTrue($read->equals(ProxyConfigSecret::bearer('ann:p')));
    }

    #[Test]
    public function refusesAUserWithAColon(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'user has a colon, which would start the password.',
        ));

        ProxyConfigSecret::basic('a:b', 'c');
    }

    #[Test]
    public function refusesHeadersWithoutNames(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'headers is a list. Give each value a name.',
        ));

        ProxyConfigSecret::headers(['a']);
    }

    #[Test]
    public function refusesAHeaderThatIsNoText(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'headers has a value of the type int. Each value has to be a text.',
        ));

        // @phpstan-ignore argument.type (PHP can't check the values of an array)
        ProxyConfigSecret::headers(['X-Key' => 1]);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function emptyCredentials(): iterable
    {
        yield 'a token' => [static fn() => ProxyConfigSecret::bearer(''), 'token is blank'];
        yield 'a token of spaces' => [
            static fn() => ProxyConfigSecret::bearer(" \t\u{A0}"),
            'token is blank',
        ];
        yield 'a user and a password' => [
            static fn() => ProxyConfigSecret::basic('', ''),
            'user and password are blank',
        ];
        yield 'a user and a password of spaces' => [
            static fn() => ProxyConfigSecret::basic(' ', "\n"),
            'user and password are blank',
        ];
        yield 'no headers' => [static fn() => ProxyConfigSecret::headers([]), 'headers is empty'];
        yield 'a header' => [
            static fn() => ProxyConfigSecret::headers(['X-Region' => 'eu', 'X-Key' => '']),
            'A value of headers is blank',
        ];
        yield 'a header of spaces' => [
            static fn() => ProxyConfigSecret::headers(['X-Key' => '  ']),
            'A value of headers is blank',
        ];
        $replies = ['""', '"  "', '":"', '" : "', '{}', '{"X-Region":"eu","X-Key":""}'];
        foreach ([...$replies, '{"X-Key":" "}'] as $json) {
            $secret = ProxyConfigSecret::read(Decode::body($json), 'reply.secret');
            yield "{$json} that was read" => [
                static fn() => $secret->wire(),
                'secret has a blank credential',
            ];
        }
    }

    /** @param \Closure(): mixed $use */
    #[Test]
    #[DataProvider('emptyCredentials')]
    public function refusesAnEmptyCredential(\Closure $use, string $problem): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            "{$problem}. For a proxy config without a credential, clear secret and authMechanism"
                . ' with null.',
        ));

        $use();
    }

    /** The error about the text says more than one about a blank credential. */
    #[Test]
    public function takesATextThatIsNotValidForNoBlankOne(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('secret is not valid UTF-8.'));

        Write::encode(ProxyConfigSecret::bearer("\xFF"), 'secret');
    }

    /** Some services take a key as the user, and others take it as the password. */
    #[Test]
    public function takesAUserOrAPasswordAlone(): void
    {
        self::assertSame('"key:"', Write::encode(ProxyConfigSecret::basic('key', ''), 'secret'));
        self::assertSame('":key"', Write::encode(ProxyConfigSecret::basic('', 'key'), 'secret'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function brokenReplies(): iterable
    {
        yield 'a number' => ['1', 'reply.secret is not a text or an object'];
        yield 'a list' => ['["a"]', 'reply.secret is not a text or an object'];
        yield 'a header that is no text' => ['{"X-Key":1}', 'reply.secret.* is not a text'];
    }

    #[Test]
    #[DataProvider('brokenReplies')]
    public function refusesAReplyOfAnotherType(string $json, string $message): void
    {
        $this->expectExceptionObject(new InvalidReply($message));

        ProxyConfigSecret::read(Decode::body($json), 'reply.secret');
    }

    /** @return iterable<string, array{ProxyConfigSecret}> */
    public static function secrets(): iterable
    {
        yield 'a token' => [ProxyConfigSecret::bearer(Values::SECRET)];
        yield 'a password' => [ProxyConfigSecret::basic('ann', Values::SECRET)];
        yield 'headers' => [ProxyConfigSecret::headers(['X-Key' => Values::SECRET])];
        yield 'no headers' => [ProxyConfigSecret::read(new \stdClass(), 'reply')];
    }

    #[Test]
    #[DataProvider('secrets')]
    public function showsTheCredentialInNoForm(ProxyConfigSecret $secret): void
    {
        foreach (Values::forms($secret) as $form => $text) {
            self::assertNotSame('', $text, $form);
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
        self::assertSame('[REDACTED]', (string) $secret);
        self::assertSame('"[REDACTED]"', json_encode($secret));
        self::assertStringContainsString('[REDACTED]', print_r($secret, true));
    }

    #[Test]
    public function showsTheCredentialInNoTrace(): void
    {
        $traces = [
            Values::trace(static fn(): mixed => ProxyConfigSecret::basic('a:b', Values::SECRET)),
            Values::trace(static fn(): mixed => ProxyConfigSecret::headers([Values::SECRET])),
            Values::trace(static fn(): mixed => ProxyConfigSecret::read([Values::SECRET], 'reply')),
        ];

        self::assertStringNotContainsString(Values::SECRET, implode('', $traces));
    }

    #[Test]
    #[DataProvider('secrets')]
    public function cannotBeSerialized(ProxyConfigSecret $secret): void
    {
        $this->expectExceptionObject(new \LogicException(
            'A ProxyConfigSecret cannot be serialized. Store the credential itself.',
        ));

        serialize($secret);
    }

    #[Test]
    public function cannotBeUnserialized(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'A ProxyConfigSecret cannot be unserialized.',
        ));

        unserialize('O:24:"Permit\ProxyConfigSecret":0:{}');
    }
}
