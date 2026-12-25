<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

/**
 * An HTTP server on 127.0.0.1 in a process of its own. It answers each request with the next
 * planned step, on whatever connection the request comes, and keeps all requests. The process ends
 * with this object, because its input closes then.
 *
 * @phpstan-type Step list<array{string, string|int|float}>
 * @phpstan-type Received array{
 *     method: string,
 *     target: string,
 *     headers: list<array{string, string}>,
 *     body: string,
 *     connection: int,
 * }
 */
final class StubServer
{
    private const float LIMIT = 5.0;
    /** Longer than any test. */
    private const float STALL = 3600.0;

    public readonly string $url;

    /** @var resource */
    private readonly mixed $process;

    /** @var array<int, resource> */
    private readonly array $pipes;

    /** @param string|null $certificate A PEM file with a certificate and its key, for https: */
    public function __construct(?string $certificate = null)
    {
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/server.php'];
        if ($certificate !== null) {
            $command[] = $certificate;
        }
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('The stub server did not start.');
        }
        /** @var array<int, resource> $pipes */
        $this->process = $process;
        $this->pipes = $pipes;
        $this->url = ($certificate === null ? 'http' : 'https') . '://' . trim($this->line(), "\n");
    }

    /** Ends the process now, so that later connections are refused. */
    public function stop(): void
    {
        array_map(fclose(...), $this->pipes);
        proc_close($this->process);
    }

    /**
     * Plans the answers to the next requests, one step for each.
     *
     * @param Step ...$steps
     */
    public function then(array ...$steps): void
    {
        $this->ask(['do' => 'then', 'steps' => array_values($steps)]);
    }

    /** @return list<Received> All requests so far, in the order in which they came */
    public function requests(): array
    {
        return array_map(static function (array $request): array {
            $request['body'] = (string) base64_decode($request['body'], true);

            return $request;
        }, $this->ask(['do' => 'requests'])['requests']);
    }

    /** Returns how many connections were opened. */
    public function connections(): int
    {
        return $this->ask(['do' => 'count'])['connections'];
    }

    /**
     * Returns how many connections are open now.
     *
     * @phpstan-impure
     */
    public function open(): int
    {
        return $this->ask(['do' => 'count'])['open'];
    }

    /**
     * Returns how many connections are open, and waits up to a second for the expected number. The
     * server sees the end of a connection a moment later.
     */
    public function openSoon(int $expected): int
    {
        for ($try = 0; $try < 100 && $this->open() !== $expected; ++$try) {
            usleep(10_000);
        }

        return $this->open();
    }

    /** Returns how many planned steps no request has used. */
    public function unused(): int
    {
        return $this->ask(['do' => 'count'])['unused'];
    }

    /**
     * @param array<string, string> $headers Content-Length and Content-Type have defaults
     * @return Step
     */
    public static function reply(int $status, string $body = '', array $headers = []): array
    {
        $headers += ['Content-Type' => 'application/json'];
        if ($status !== 204) {
            $headers += ['Content-Length' => (string) \strlen($body)];
        }
        $head = "HTTP/1.1 {$status} Stub\r\n";
        foreach ($headers as $name => $value) {
            $head .= "{$name}: {$value}\r\n";
        }

        return self::raw("{$head}\r\n{$body}");
    }

    /** @return Step These bytes, and nothing around them */
    public static function raw(string $bytes): array
    {
        return [['send', base64_encode($bytes)]];
    }

    /** @return Step A body of this length */
    public static function large(int $bytes, int $status = 200): array
    {
        return [
            ...self::reply($status, '', ['Content-Length' => (string) $bytes]),
            ['fill', $bytes],
        ];
    }

    /** @return Step No answer: the connection closes */
    public static function drop(): array
    {
        return [['close', '']];
    }

    /** @return Step The headers and a part of the body, and then the connection closes */
    public static function cut(int $status = 200): array
    {
        return self::closing(self::reply($status, '{"key":', ['Content-Length' => '100']));
    }

    /** @return Step No answer, and the connection stays open */
    public static function stall(): array
    {
        return [['wait', self::STALL]];
    }

    /** @return Step The headers and a part of the body, and the connection stays open */
    public static function stallBody(): array
    {
        return [...self::reply(200, '{"key":', ['Content-Length' => '100']), ...self::stall()];
    }

    /** @return Step A body that never ends, one byte after each pause */
    public static function drip(float $pause): array
    {
        $step = self::reply(200, '', ['Content-Length' => '1000']);
        for ($byte = 0; $byte < 100; ++$byte) {
            array_push($step, ['wait', $pause], ...self::raw('a'));
        }

        return $step;
    }

    /**
     * @param Step $step
     * @return Step The same after a pause
     */
    public static function delayed(float $seconds, array $step): array
    {
        return [['wait', $seconds], ...$step];
    }

    /**
     * @param Step $step
     * @return Step The same, and then the connection closes without a word about it
     */
    public static function closing(array $step): array
    {
        return [...$step, ...self::drop()];
    }

    /**
     * @param array<string, mixed> $command
     * @return array{connections: int, open: int, requests: list<Received>, unused: int}
     */
    private function ask(array $command): array
    {
        fwrite($this->pipes[0], json_encode($command, JSON_THROW_ON_ERROR) . "\n");
        /** @var array{connections: int, open: int, requests: list<Received>, unused: int} $answer */
        $answer = json_decode($this->line(), true, 512, JSON_THROW_ON_ERROR);

        return $answer;
    }

    private function line(): string
    {
        $read = [$this->pipes[1]];
        $none = null;
        $line = stream_select($read, $none, $none, (int) self::LIMIT) === 1
            ? fgets($this->pipes[1])
            : false;

        return $line === false
            ? throw new \RuntimeException('The stub server did not answer within 5 seconds.')
            : $line;
    }
}
