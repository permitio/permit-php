<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal Collects one reply in the callbacks of curl. They never throw. */
final class ReplyReader
{
    /** @var array<string, string> */
    public array $headers = [];

    public string $body = '';

    public bool $tooLong = false;

    public function __construct(private readonly int $max) {}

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
        if (\strlen($this->body) + \strlen($data) > $this->max) {
            $this->tooLong = true;
            $this->body = '';

            return 0;
        }
        $this->body .= $data;

        return \strlen($data);
    }
}
