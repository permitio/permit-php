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
    private const int MAX_BODY = 64 * 1024 * 1024;

    /** The longest time that libcurl takes on every platform. */
    private const float MAX_SECONDS = 2_000_000.0;

    /**
     * Errors that end before a request is sent: proxy or host not found, not connected, TLS
     * handshake, certificate, CA file.
     */
    private const array NOT_SENT = [5, 6, 7, 35, 60, 77];

    /** @var list<\CurlHandle> Handles without a transfer. Each keeps its connections. */
    private array $idle = [];

    private int $process;

    private bool $closed = false;

    /** @param string|null $caFile A PEM file with the certificates to trust */
    public function __construct(private readonly ?string $caFile = null)
    {
        $this->process = (int) getmypid();
    }

    public function send(#[\SensitiveParameter] Request $request, Deadline $deadline): Reply
    {
        if ($this->closed) {
            throw new \LogicException('The Permit client is closed.');
        }
        $left = $deadline->left();
        if ($left <= 0.0) {
            throw new NoReply('no time was left', timedOut: true, maybeSent: false);
        }
        $reply = new ReplyReader(self::MAX_BODY);
        $options = $this->options($request, $left) + $reply->options();
        $handle = $this->take();
        // Without this check, a request could go out without the options after the refused one.
        if ($handle === false || !curl_setopt_array($handle, $options)) {
            throw new NoReply('curl cannot send the request', maybeSent: false);
        }
        $done = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $tunnel = curl_getinfo($handle, CURLINFO_HTTP_CONNECTCODE);
        $error = curl_errno($handle);
        $why = curl_error($handle);
        curl_reset($handle);
        $this->idle[] = $handle;
        if ($reply->tooLong || ($done !== false && $error === CURLE_OK)) {
            return new Reply($status, $reply->headers, $reply->body, cut: $reply->tooLong);
        }

        throw match (true) {
            $tunnel >= 300 => new NoReply(
                "the proxy answered {$tunnel} to CONNECT",
                maybeSent: false,
            ),
            $error === CURLE_OPERATION_TIMEDOUT => new NoReply($why, timedOut: true),
            // This text of curl quotes the setting, which can have a password.
            str_starts_with($why, 'Unsupported proxy') => new NoReply(
                'libcurl cannot use the proxy that https_proxy or all_proxy names',
                maybeSent: false,
            ),
            // This one names the host. With an "@" and a slash in it, that is a part of a password.
            $error === CURLE_COULDNT_RESOLVE_PROXY => new NoReply(
                'libcurl cannot find the host of the proxy that https_proxy or all_proxy names',
                maybeSent: false,
            ),
            default => new NoReply(
                $why === '' ? (string) curl_strerror($error) : $why,
                maybeSent: !\in_array($error, self::NOT_SENT, true),
            ),
        };
    }

    public function close(): void
    {
        $this->closed = true;
        $this->idle = [];
    }

    private function take(): \CurlHandle|false
    {
        // After a fork both processes would write to the same connections.
        if (getmypid() !== $this->process) {
            $this->process = (int) getmypid();
            $this->idle = [];
        }

        return array_pop($this->idle) ?? curl_init();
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
        }
        if (\defined('CURLOPT_PREREQFUNCTION')) {
            // libcurl sends a request again if a reused connection dies before the first byte of
            // the reply. This stops the second one. PHP has the option from 8.4 on.
            $sent = 0;
            $options[\CURLOPT_PREREQFUNCTION] = static function () use (&$sent): int {
                return ++$sent > 1 ? \CURL_PREREQFUNC_ABORT : \CURL_PREREQFUNC_OK;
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
