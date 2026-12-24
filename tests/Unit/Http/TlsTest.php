<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\ClientOptions;
use Permit\Internal\Http\CurlTransport;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\Request;
use Permit\Permit;
use Permit\Scope;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The certificate of the server is made for each test, and names only 127.0.0.1. */
final class TlsTest extends TestCase
{
    /** @var resource A file that ends with the test */
    private mixed $file;
    private string $path;
    private StubServer $server;

    protected function setUp(): void
    {
        [$this->file, $this->path] = self::file(self::certificate());
        $this->server = new StubServer($this->path);
    }

    protected function tearDown(): void
    {
        fclose($this->file);
    }

    #[Test]
    public function trustsTheCertificatesOfTheFile(): void
    {
        $this->server->then(StubServer::reply(200, '"safe"'));

        $reply = $this->send($this->server->url, $this->path);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame('"safe"', $reply->body);
    }

    #[Test]
    public function trustsTheFileOfTheClientOptionsForBothServers(): void
    {
        $this->server->then(StubServer::reply(204), StubServer::reply(204));
        $url = $this->server->url;
        foreach ([false, true] as $factsViaPdp) {
            $options = new ClientOptions(
                scope: new Scope('p', 'e'),
                factsViaPdp: $factsViaPdp,
                caFile: $this->path,
            );
            (new Permit('key', $url, $url, $options))->users()->delete('ann');
        }

        self::assertSame(
            ['/v2/facts/p/e/users/ann', '/facts/users/ann'],
            array_column($this->server->requests(), 'target'),
        );
    }

    #[Test]
    public function refusesACertificateThatNobodyTrusts(): void
    {
        $this->assertRefused($this->send($this->server->url, null));
    }

    #[Test]
    public function refusesTheCertificateOfAnotherHost(): void
    {
        $url = str_replace('127.0.0.1', 'localhost', $this->server->url);

        $this->assertRefused($this->send($url, $this->path));
    }

    #[Test]
    public function refusesAFileWithoutACertificate(): void
    {
        $this->assertRefused($this->send($this->server->url, __FILE__));
    }

    private function assertRefused(Reply|NoReply $result): void
    {
        self::assertInstanceOf(NoReply::class, $result);
        self::assertFalse($result->maybeSent);
        self::assertFalse($result->timedOut);
        self::assertNotSame('', $result->getMessage());
        self::assertSame([], $this->server->requests());
    }

    private function send(string $url, ?string $caFile): Reply|NoReply
    {
        $request = new Request('GET', "{$url}/", direct: true);
        try {
            return (new CurlTransport($caFile))->send($request, Deadline::after(5.0));
        } catch (NoReply $e) {
            return $e;
        }
    }

    /** Returns a certificate that signs itself, and its key. */
    private static function certificate(): string
    {
        [$config, $path] = self::file("[req]\ndistinguished_name = name\n[name]\n[extensions]\n"
            . "subjectAltName = IP:127.0.0.1\n");
        $options = [
            'config' => $path,
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
            'digest_alg' => 'sha256',
            'x509_extensions' => 'extensions',
        ];
        $key = openssl_pkey_new($options);
        self::assertNotFalse($key);
        $request = openssl_csr_new(['commonName' => 'stub'], $key, $options);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $request);
        self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        $certificate = openssl_csr_sign($request, null, $key, 1, $options);
        self::assertNotFalse($certificate);
        openssl_x509_export($certificate, $certificateText);
        openssl_pkey_export($key, $keyText, null, $options);
        self::assertIsString($certificateText);
        self::assertIsString($keyText);
        fclose($config);

        return $certificateText . $keyText;
    }

    /** @return array{resource, string} A temporary file with this text, and its path */
    private static function file(string $text): array
    {
        $file = tmpfile();
        self::assertNotFalse($file);
        fwrite($file, $text);

        return [$file, stream_get_meta_data($file)['uri'] ?? ''];
    }
}
