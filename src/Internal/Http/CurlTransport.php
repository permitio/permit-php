<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/**
 * Sends requests with ext-curl, and keeps the connections to one server open.
 *
 * @internal
 */
final class CurlTransport implements Transport
{
    /** The longest time that libcurl takes on every platform. */
    private const float MAX_SECONDS = 2_000_000.0;

    /** `CURL_PREREQFUNC_OK` and `CURL_PREREQFUNC_ABORT`, which PHP has from 8.4 on. */
    private const int SEND = 0;
    private const int ABORT = 1;

    /** Versions of libcurl, in the form of `curl_version()`. */
    private const int CURL_8_21 = 0x081500;
    private const int CURL_8_22 = 0x081600;
    private const int CURL_8_24 = 0x081800;

    /** One second in nanoseconds, and a tenth more because libcurl reads another clock. */
    private const int A_SECOND_AGO = 1_100_000_000;

    /**
     * @var list<array{\CurlHandle, int}> Handles without a transfer, and the time of the last one.
     *     Each keeps its connection.
     */
    private array $idle = [];

    /** @var list<array{\CurlHandle, int}> Those that a forked process has from its parent. */
    private array $inherited = [];

    private readonly int $curl;

    private int $process;

    private bool $closed = false;

    /**
     * @param string|null $caFile A PEM file with the certificates to trust
     * @param int|null $curl The version of libcurl. Tests replace it.
     */
    public function __construct(private readonly ?string $caFile = null, ?int $curl = null)
    {
        $this->curl = $curl ?? self::version();
        $this->process = (int) getmypid();
    }

    public function send(#[\SensitiveParameter] Request $request, Deadline $deadline): Reply
    {
        if ($this->closed) {
            throw NoReply::closed(maybeSent: false);
        }
        $left = $deadline->left();
        if ($left <= 0.0) {
            throw new NoReply('no time was left', timedOut: true, maybeSent: false);
        }
        $reply = new ReplyReader();
        $options = $this->options($request, $left) + $reply->options();
        [$handle, $unchecked] = $this->take();
        if ($unchecked) {
            $options[CURLOPT_FRESH_CONNECT] = true;
        }
        // Without this check, a request could go out without the options after the refused one.
        if ($handle === false || !curl_setopt_array($handle, $options)) {
            throw new NoReply('curl cannot send the request', maybeSent: false);
        }
        $done = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $tunnel = curl_getinfo($handle, CURLINFO_HTTP_CONNECTCODE);
        // curl sets this time when it has sent the request, on a new connection or an open one. But
        // 8.21 to 8.23 set it without a request too. Not every other version counts the bytes.
        $sent = $this->curl >= self::CURL_8_21 && $this->curl < self::CURL_8_24
            ? curl_getinfo($handle, CURLINFO_REQUEST_SIZE) > 0
            : curl_getinfo($handle, CURLINFO_PRETRANSFER_TIME) > 0.0;
        $error = curl_errno($handle);
        $why = curl_error($handle);
        $this->keep($handle);
        if ($reply->tooLong || ($done !== false && $error === CURLE_OK)) {
            return new Reply($status, $reply->headers, $reply->body, cut: $reply->tooLong);
        }

        if ($tunnel >= 300) {
            throw new NoReply(
                "the proxy answered {$tunnel} to CONNECT",
                maybeSent: false,
                loginRefused: $tunnel === 407,
            );
        }

        throw NoReply::ofCurl($error, $why, $sent, $deadline->left());
    }

    public function close(): void
    {
        $this->closed = true;
        $this->leaveToTheParent();
        $this->idle = [];
    }

    /** Returns the version of libcurl, or 0 if PHP does not tell it. */
    private static function version(): int
    {
        $version = curl_version();
        $number = $version === false ? null : $version['version_number'] ?? null;

        return \is_int($number) ? $number : 0;
    }

    /**
     * Before curl uses a connection again, it looks whether the server has closed it. But 8.22 and
     * 8.23 do not look if the connection was used less than a second ago.
     *
     * @return array{\CurlHandle|false, bool} A handle, and whether curl would not look
     */
    private function take(): array
    {
        $this->leaveToTheParent();
        $last = array_pop($this->idle);
        if ($last === null) {
            return [curl_init(), false];
        }
        [$handle, $used] = $last;
        $looksLate = $this->curl >= self::CURL_8_22 && $this->curl < self::CURL_8_24;

        return [$handle, $looksLate && hrtime(true) - $used < self::A_SECOND_AGO];
    }

    /**
     * After a fork, both processes have the same connections. So the child must not write to them,
     * and also not end them: the end of a TLS connection is a message to the server.
     */
    private function leaveToTheParent(): void
    {
        if (getmypid() !== $this->process) {
            $this->process = (int) getmypid();
            $this->inherited = [...$this->inherited, ...$this->idle];
            $this->idle = [];
        }
    }

    /** Keeps the connection for later calls, unless the handler of a signal closed the client. */
    private function keep(\CurlHandle $handle): void
    {
        curl_reset($handle);
        if (!$this->closed) {
            $this->idle[] = [$handle, hrtime(true)];
        }
    }

    /** @return array<int, mixed> */
    private function options(#[\SensitiveParameter] Request $request, float $seconds): array
    {
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => self::lines($request),
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PATH_AS_IS => true,
            // 0 would mean that there is no limit.
            CURLOPT_TIMEOUT_MS => (int) max(1.0, ceil(min($seconds, self::MAX_SECONDS) * 1000)),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FRESH_CONNECT => $request->newConnection,
            // A handle needs one connection. Each new one would stay open next to the others.
            CURLOPT_MAXCONNECTS => 1,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            // A proxy that opens a tunnel gets none of the headers, and none of its own are kept.
            CURLOPT_HEADEROPT => CURLHEADER_SEPARATE,
            CURLOPT_SUPPRESS_CONNECT_HEADERS => true,
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        if ($request->direct) {
            $options[CURLOPT_NOPROXY] = '*';
        }
        if ($this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
            // Many builds of libcurl also trust a folder of the system. This replaces it with a
            // path that has nothing below it. Null does not work here: PHP passes an empty text,
            // and many versions of libcurl then fail before they send a request.
            $options[CURLOPT_CAPATH] = $this->caFile;
        }
        // PHP has this option from 8.4 on, so on 8.3 a static analyser does not know the name.
        $beforeRequest = \defined('CURLOPT_PREREQFUNCTION')
            ? \constant('CURLOPT_PREREQFUNCTION')
            : null;
        if (\is_int($beforeRequest)) {
            // libcurl sends a request again if a reused connection dies before the first byte of
            // the reply. This stops the second one.
            $sent = 0;
            $options[$beforeRequest] = static function () use (&$sent): int {
                return ++$sent > 1 ? self::ABORT : self::SEND;
            };
        }

        return $options;
    }

    /** @return list<string> */
    private static function lines(#[\SensitiveParameter] Request $request): array
    {
        $headers = $request->headers;
        // Without a body curl would leave the length out, and some servers then answer 411.
        if ($request->body === null && \in_array($request->method, ['POST', 'PUT', 'PATCH'], true)) {
            $headers['Content-Length'] = '0';
        }
        // curl would wait for "100 Continue" before it sends a long body.
        $lines = ['Expect:'];
        foreach ($headers as $name => $value) {
            if (strpbrk($value, "\r\n\0") !== false) {
                throw new \InvalidArgumentException("The header {$name} holds a line break.");
            }
            $lines[] = "{$name}: {$value}";
        }

        return $lines;
    }
}
