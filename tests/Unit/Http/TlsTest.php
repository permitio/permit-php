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
        $transport = new CurlTransport($this->path);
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

    private function send(string $url, ?string $caFile): Reply|NoReply
    {
        $request = new Request('GET', "{$url}/", direct: true);
        try {
            return (new CurlTransport($caFile))->send($request, Deadline::after(5.0));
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
