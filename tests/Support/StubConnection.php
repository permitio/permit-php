<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

/** One connection of a client in the process of the stub server. */
final class StubConnection
{
    private const int BLOCK = 1_048_576;

    /** The bytes that came and are no complete request yet. */
    public string $in = '';

    /** The bytes that wait to be sent. */
    public string $out = '';

    /** The time of the next action. */
    public float $wakes = 0.0;

    /** @var list<array{string, string|int|float}> What is left of the steps */
    public array $actions = [];

    /** @param resource $socket */
    public function __construct(public readonly mixed $socket, public readonly int $number) {}

    /** Runs the actions up to one that sends or waits. Returns false when the connection ends. */
    public function advance(float $now): bool
    {
        while ($this->out === '' && $this->wakes <= $now && $this->actions !== []) {
            [$name, $value] = array_shift($this->actions);
            if ($name === 'close') {
                return false;
            }
            match ($name) {
                'send' => $this->out = (string) base64_decode((string) $value, true),
                'fill' => $this->fill((int) $value),
                'wait' => $this->wakes = $now + (float) $value,
                default => throw new \LogicException("There is no action {$name}."),
            };
        }

        return true;
    }

    /** Sends what the client takes now. Returns false if it is gone. */
    public function flush(): bool
    {
        $sent = fwrite($this->socket, $this->out);
        $this->out = $sent === false ? '' : substr($this->out, $sent);

        return $sent !== false;
    }

    private function fill(int $bytes): void
    {
        $this->out = str_repeat('a', min($bytes, self::BLOCK));
        if ($bytes > self::BLOCK) {
            array_unshift($this->actions, ['fill', $bytes - self::BLOCK]);
        }
    }
}
