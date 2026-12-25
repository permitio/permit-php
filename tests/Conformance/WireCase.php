<?php

declare(strict_types=1);

namespace Permit\Tests\Conformance;

/** What a runner needs of one wire case. The stub server has the replies, and compares. */
final readonly class WireCase
{
    /** Every key that a case can have. */
    private const array KEYS = [
        'about', 'args', 'client', 'derive', 'do', 'fail', 'hides', 'id', 'may_skip', 'ok',
        'operation', 'repeat', 'reply', 'request', 'take',
    ];

    /** The method, such as `users.get` */
    public string $do;
    public \stdClass $args;
    /** The settings that differ from the default */
    public \stdClass $client;
    /** The settings of a copy of the client */
    public \stdClass $derive;
    /** The setting `wait_for_sync` of a copy of the service */
    public ?\stdClass $wait;
    /** Whether to call the iterator in place of the method */
    public bool $iterates;
    /** How many items of the iterator to read, or null for all */
    public ?int $take;
    /** How often to make the call */
    public int $repeat;
    /** The result, or null if there is none or the call fails */
    public mixed $ok;
    /** Whether the case has texts that the SDK may not show */
    public bool $hides;
    /** Whether the SDK can leave out a null of the body in place of refusing it */
    public bool $canLeaveNullOut;

    public function __construct(\stdClass $case)
    {
        $fields = (array) $case;
        $unknown = array_diff(array_keys($fields), self::KEYS);
        if ($unknown !== []) {
            throw new BadCase('A case has an unknown key: ' . implode(', ', $unknown) . '.');
        }
        $derive = self::object($fields['derive'] ?? new \stdClass());
        $wait = $derive->wait_for_sync ?? null;
        unset($derive->wait_for_sync);
        $do = $fields['do'] ?? null;
        $this->do = \is_string($do) ? $do : throw new BadCase('A case names no method.');
        $this->args = self::object($fields['args'] ?? null);
        $this->client = self::object($fields['client'] ?? new \stdClass());
        $this->derive = $derive;
        $this->wait = $wait === null ? null : self::object($wait);
        $this->iterates = \array_key_exists('take', $fields);
        $this->take = isset($fields['take']) ? self::count($fields['take']) : null;
        $this->repeat = self::count($fields['repeat'] ?? 1);
        $this->ok = $fields['ok'] ?? null;
        $this->hides = isset($fields['hides']);
        $this->canLeaveNullOut = \in_array(
            'null_left_out',
            (array) ($fields['may_skip'] ?? []),
            true,
        );
    }

    private static function object(mixed $value): \stdClass
    {
        return $value instanceof \stdClass
            ? $value
            : throw new BadCase('A case has another value in place of an object.');
    }

    private static function count(mixed $value): int
    {
        return \is_int($value) && $value > 0
            ? $value
            : throw new BadCase('A case has a count that is no whole number above 0.');
    }
}
