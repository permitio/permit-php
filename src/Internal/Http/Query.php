<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\NotSet;

/** @internal The query of one request. */
final readonly class Query
{
    /** @param list<string> $pairs Encoded, such as "page=2" */
    private function __construct(private array $pairs) {}

    /** @return array<array-key, mixed> */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'pairs');
    }

    /**
     * NotSet and null are left out, true and false are sent as texts, a list repeats the name, and
     * an empty text is sent. An empty list is refused: without the parameter the API would return
     * more.
     *
     * @param array<array-key, string|int|float|bool|\BackedEnum|list<string>|NotSet|null> $values
     * @throws \InvalidArgumentException If a value can't be sent
     */
    public static function of(#[\SensitiveParameter] array $values): self
    {
        $pairs = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            if (preg_match('//u', $name) !== 1) {
                throw new \InvalidArgumentException(
                    'The name of a query parameter is not valid UTF-8.',
                );
            }
            if ($value === []) {
                throw new \InvalidArgumentException("The query {$name} is an empty list.");
            }
            foreach (\is_array($value) ? $value : [$value] as $item) {
                if ($item !== null && $item !== NotSet::Value) {
                    $pairs[] = rawurlencode($name) . '=' . rawurlencode(self::item($name, $item));
                }
            }
        }

        return new self($pairs);
    }

    /** Returns a query with the parameters of both. */
    public function and(self $other): self
    {
        return new self([...$this->pairs, ...$other->pairs]);
    }

    /** Returns the encoded query without a question mark, or an empty text. */
    public function text(): string
    {
        return implode('&', $this->pairs);
    }

    /**
     * Returns the shortest decimal that gives the same number, without an exponent and without
     * zeros at the end. The settings of PHP and the locale don't change it.
     *
     * @throws \InvalidArgumentException If it is not finite
     */
    public static function decimal(int|float $number): string
    {
        if (\is_int($number)) {
            return (string) $number;
        }
        if (!is_finite($number)) {
            throw new \InvalidArgumentException(
                'A query cannot have a number that is not finite.',
            );
        }
        // The sum turns -0.0 into 0.0. A precision of -1 asks for the shortest text.
        $text = sprintf('%.*H', -1, $number + 0.0);
        if (preg_match('/\A(-?)(\d)\.(\d+)E([+-]\d+)\z/', $text, $part) !== 1) {
            return $text;
        }
        [, $sign, $first, $rest, $exponent] = $part;
        $digits = rtrim($first . $rest, '0');
        $point = 1 + (int) $exponent;
        if ($point <= 0) {
            return "{$sign}0." . str_repeat('0', -$point) . $digits;
        }
        $fraction = substr($digits, $point);

        return $sign . str_pad(substr($digits, 0, $point), $point, '0')
            . ($fraction === '' ? '' : ".{$fraction}");
    }

    private static function item(string $name, string|int|float|bool|\BackedEnum $item): string
    {
        $item = $item instanceof \BackedEnum ? $item->value : $item;

        return match (true) {
            \is_bool($item) => $item ? 'true' : 'false',
            \is_string($item) => preg_match('//u', $item) === 1
                ? Arguments::noModel("The query {$name}", $item)
                : throw new \InvalidArgumentException("The query {$name} is not valid UTF-8."),
            default => self::decimal($item),
        };
    }
}
