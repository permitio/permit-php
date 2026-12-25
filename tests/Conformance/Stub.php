<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

/**
 * The stub server of the spec kit, in a process of its own. It plays the replies of a case, records
 * the requests, and compares. It ends with the process of the tests, because its input ends then.
 */
final class Stub
{
    private const string KIT = __DIR__ . '/../../api-specs/kit.py';

    /** The most seconds for the start and for an answer. */
    private const int LIMIT = 30;

    private static ?self $running = null;

    private readonly \CurlHandle $curl;

    /**
     * @param non-empty-string $control
     * @param resource $process The server ends when nothing refers to this any more
     */
    private function __construct(
        public readonly string $api,
        public readonly string $pdp,
        private readonly string $control,
        private readonly mixed $process,
    ) {
        $this->curl = curl_init();
    }

    /** Returns the server of this process, and starts one if none is running. */
    public static function running(): self
    {
        $server = self::$running;
        if ($server === null || !proc_get_status($server->process)['running']) {
            $server = self::$running = self::start();
        }

        return $server;
    }

    /** Starts a case from its first reply, and returns it. */
    public function load(string $id): \stdClass
    {
        return $this->command('/case', ['id' => $id]);
    }

    /** @return mixed The body of the only request since load(), or null if there was none */
    public function sent(): mixed
    {
        $requests = $this->command('/requests')->requests ?? null;
        if (!\is_array($requests) || \count($requests) > 1) {
            throw new \RuntimeException('The stub server recorded more than one request.');
        }
        $request = $requests[0] ?? null;
        $body = $request instanceof \stdClass ? $request->body : null;

        return \is_string($body)
            ? json_decode($body, false, Cases::LEVELS, JSON_THROW_ON_ERROR)
            : null;
    }

    /**
     * Compares the requests since load(), and this result.
     *
     * @param array<string, mixed> $result With `ok`, `fail` or `unsupported`, and perhaps `texts`
     * @return list<mixed> A text for each difference
     */
    public function verdict(array $result): array
    {
        $problems = $this->command('/verdict', $result)->problems ?? null;

        return \is_array($problems)
            ? array_values($problems)
            : throw new \RuntimeException('The stub server gave no verdict.');
    }

    private static function start(): self
    {
        $process = proc_open(
            ['python3', '-B', self::KIT, 'stub', '--until-eof'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w']],
            $pipes,
        );
        $read = $process === false ? [] : [$pipes[1]];
        $none = null;
        $isReady = $read !== [] && stream_select($read, $none, $none, self::LIMIT) === 1;
        $line = $isReady ? fgets($pipes[1]) : false;
        if ($process === false || $line === false) {
            throw new \RuntimeException(
                'The stub server did not start. It needs Python 3.11 or later as python3.',
            );
        }
        /** @var array{api: string, pdp: string, control: non-empty-string} $urls */
        $urls = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

        return new self($urls['api'], $urls['pdp'], $urls['control'], $process);
    }

    /** @param array<string, mixed>|null $body Null for a question, which has none */
    private function command(string $path, ?array $body = null): \stdClass
    {
        $flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
        $method = $body === null
            ? [CURLOPT_HTTPGET => true]
            : [CURLOPT_POSTFIELDS => json_encode($body, $flags, Cases::LEVELS)];
        curl_setopt_array($this->curl, $method + [
            CURLOPT_URL => "{$this->control}{$path}",
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_NOPROXY => '*',
            // The server sends the headers and the body one after the other. On Linux, the body then
            // comes 40 ms late if the connection was used before. macOS has no such delay, and too
            // few ports for a new connection each time.
            CURLOPT_FORBID_REUSE => PHP_OS_FAMILY === 'Linux',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::LIMIT,
        ]);
        $reply = curl_exec($this->curl);
        $status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $answer = \is_string($reply)
            ? json_decode($reply, false, Cases::LEVELS, JSON_THROW_ON_ERROR)
            : null;

        return $status === 200 && $answer instanceof \stdClass
            ? $answer
            : throw new \RuntimeException("The stub server answered {$path} with {$status}: "
                . ($reply === false ? curl_error($this->curl) : $reply));
    }
}
