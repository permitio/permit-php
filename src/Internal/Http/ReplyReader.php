<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal Collects one reply in the callbacks of curl. They never throw. */
final class ReplyReader
{
    /** The most bytes of a body with status 200 to 299. */
    private const int MAX = 64 * 1024 * 1024;

    /**
     * The most bytes of any other body, of which an exception keeps only a part. PHP can need
     * about 60 times the size of a JSON text to read it.
     */
    private const int MAX_ERROR = 1024 * 1024;

    /** @var array<string, string> */
    public array $headers = [];

    public string $body = '';

    public bool $tooLong = false;

    /** @return array<int, \Closure> */
    public function options(): array
    {
        return [
            CURLOPT_HEADERFUNCTION => $this->header(...),
            CURLOPT_WRITEFUNCTION => $this->write(...),
        ];
    }

    private function header(\CurlHandle $handle, string $line): int
    {
        if (str_starts_with($line, 'HTTP/')) {
            // Another reply: an earlier one was "100 Continue".
            $this->headers = [];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $this->headers[strtolower(trim($name, " \t"))] ??= trim($value, " \t\r\n");
        }

        return \strlen($line);
    }

    private function write(\CurlHandle $handle, #[\SensitiveParameter] string $data): int
    {
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $max = $status >= 200 && $status < 300 ? self::MAX : self::MAX_ERROR;
        if (\strlen($this->body) + \strlen($data) > $max) {
            $this->tooLong = true;
            $this->body = '';

            return 0;
        }
        $this->body .= $data;

        return \strlen($data);
    }
}
