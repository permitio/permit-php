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
use Permit\Tests\Support\Certificate;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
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
        [$this->file, $this->path] = self::file(Certificate::create());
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

    /**
     * Many builds of libcurl trust a folder of the system, and then each new handle has it. Here the
     * handle gets a folder that trusts the server. OpenSSL finds a certificate there by its name, so
     * the file needs one with another name.
     */
    #[Test]
    public function trustsTheFileInPlaceOfTheFolderOfTheSystem(): void
    {
        $folder = sys_get_temp_dir() . '/permit-php-' . bin2hex(random_bytes(8));
        $certificate = openssl_x509_parse((string) file_get_contents($this->path));
        self::assertIsArray($certificate);
        self::assertIsString($certificate['hash']);
        $trusted = "{$folder}/{$certificate['hash']}.0";
        mkdir($folder);
        copy($this->path, $trusted);
        [$file, $other] = self::file(Certificate::create('other'));
        try {
            $this->server->then(StubServer::reply(200, '"safe"'));
            $withFolder = $this->send($this->server->url, null, $folder);
            $withFile = $this->send($this->server->url, $other, $folder);
        } finally {
            fclose($file);
            unlink($trusted);
            rmdir($folder);
        }

        self::assertInstanceOf(Reply::class, $withFolder);
        self::assertInstanceOf(NoReply::class, $withFile);
        self::assertCount(1, $this->server->requests());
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

    /** @return iterable<string, array{\Closure(CurlTransport, Request): mixed, int}> */
    public static function usesInAChild(): iterable
    {
        yield 'a call' => [
            static fn(CurlTransport $transport, Request $request): Reply
                => $transport->send($request, Deadline::after(5.0)),
            2,
        ];
        yield 'closing the client' => [
            static function (CurlTransport $transport): void {
                $transport->close();
            },
            1,
        ];
    }

    /**
     * The end of a TLS connection is a message to the server, and a child has the same connection.
     *
     * @param \Closure(CurlTransport, Request): mixed $use
     */
    #[Test]
    #[DataProvider('usesInAChild')]
    public function keepsTheConnectionOfTheParentInAForkedProcess(
        \Closure $use,
        int $connections,
    ): void {
        $this->server->then(...array_fill(0, 3, StubServer::reply(200)));
        // The parent has to use its connection again, with every version of libcurl.
        $transport = new CurlTransport($this->path, curl: 0x081800);
        $request = new Request('GET', "{$this->server->url}/", direct: true);
        $transport->send($request, Deadline::after(5.0));

        $child = pcntl_fork();
        if ($child === 0) {
            try {
                $use($transport, $request);
            } finally {
                // Ends the child without the rest of the test run, and without the end of PHP.
                pcntl_exec('/bin/sh', ['-c', ':']);
            }
        }
        pcntl_waitpid($child, $status);
        $transport->send($request, Deadline::after(5.0));

        $used = array_column($this->server->requests(), 'connection');
        self::assertCount($connections + 1, $used);
        self::assertSame(1, end($used));
        self::assertSame($connections, $this->server->connections());
    }

    private function assertRefused(Reply|NoReply $result): void
    {
        self::assertInstanceOf(NoReply::class, $result);
        self::assertFalse($result->maybeSent);
        self::assertFalse($result->timedOut);
        self::assertNotSame('', $result->getMessage());
        self::assertSame([], $this->server->requests());
    }

    /** @param non-empty-string|null $folder A folder that the handle of the transport trusts */
    private function send(string $url, ?string $caFile, ?string $folder = null): Reply|NoReply
    {
        $request = new Request('GET', "{$url}/", direct: true);
        $transport = new CurlTransport($caFile);
        if ($folder !== null) {
            $handle = curl_init();
            curl_setopt($handle, CURLOPT_CAPATH, $folder);
            (new \ReflectionProperty($transport, 'idle'))->setValue($transport, [[$handle, 0]]);
        }
        try {
            return $transport->send($request, Deadline::after(5.0));
        } catch (NoReply $e) {
            return $e;
        }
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
