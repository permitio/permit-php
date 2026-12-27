<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Model;
use Permit\NotSet;
use Permit\Secret;

/**
 * Checks what a caller passes, where a type of PHP can't say it. A message names the argument, and
 * never quotes the value.
 *
 * @internal
 */
final class Arguments
{
    /**
     * How the text form of a {@see Model} starts, which no key of Permit does. In a file without
     * strict types, PHP makes this text of a model that is passed in place of a key.
     */
    private const string MODEL = '/\A([A-Z]\w*)\{(?:"|\}\z)/';

    /** Returns whether a text is empty or has nothing but spaces. Invalid UTF-8 counts as blank. */
    public static function blank(string $text): bool
    {
        return preg_match('/\A\s*+\z/u', $text) !== 0;
    }

    /**
     * Returns a text that has to say something, such as a key.
     *
     * @param string $instead What the message of a blank text tells the caller to do
     * @throws \InvalidArgumentException If it is blank, not valid UTF-8, or the text form of a
     *     model
     */
    public static function text(string $name, string $text, string $instead = ''): string
    {
        if (preg_match('//u', $text) !== 1) {
            throw new \InvalidArgumentException("{$name} is not valid UTF-8.");
        }
        if (preg_match(self::MODEL, $text) !== 0) {
            throw new \InvalidArgumentException(
                "{$name} is the text form of a model. Pass the key that the model has.",
            );
        }

        return self::blank($text)
            ? throw new \InvalidArgumentException(rtrim("{$name} is blank. {$instead}"))
            : $text;
    }

    /**
     * Returns whether a text is the text form of a model of the SDK. This looks for the class, for
     * a text that can be a description as well as a key.
     */
    public static function isModel(string $text): bool
    {
        if (preg_match(self::MODEL, $text, $part) !== 1) {
            return false;
        }
        foreach (['', 'AuthZen\\', 'Decision\\', 'Model\\'] as $namespace) {
            if (is_subclass_of("Permit\\{$namespace}{$part[1]}", Model::class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns a text as it is, also a blank one, if it is not the text form of a model.
     *
     * @throws \InvalidArgumentException If it is one
     */
    public static function noModel(string $name, string $text): string
    {
        return self::isModel($text)
            ? throw new \InvalidArgumentException(
                "{$name} is the text form of a model. Pass the key that the model has.",
            )
            : $text;
    }

    /**
     * Returns a list with any content.
     *
     * @param array<array-key, mixed> $items
     * @return list<mixed>
     * @throws \InvalidArgumentException If it has names
     */
    public static function list(string $name, #[\SensitiveParameter] array $items): array
    {
        return array_is_list($items)
            ? $items
            : throw new \InvalidArgumentException(
                "{$name} is not a list, because its keys are not 0, 1, 2. Use array_values().",
            );
    }

    /**
     * Returns a list of texts.
     *
     * @param array<array-key, mixed> $texts
     * @return list<string>
     * @throws \InvalidArgumentException If it is something else
     */
    public static function texts(string $name, array $texts): array
    {
        $checked = [];
        foreach (self::list($name, $texts) as $index => $text) {
            $checked[] = \is_string($text)
                ? self::noModel("{$name}[{$index}]", $text)
                : throw self::isNot('a text', "{$name}[{$index}]", $text);
        }

        return $checked;
    }

    /**
     * Returns the text of a filter, or null if it is not set. A blank one names nothing to look
     * for.
     *
     * @throws \InvalidArgumentException If it is blank or not valid UTF-8
     */
    public static function filterText(string $name, \BackedEnum|string|NotSet $text): ?string
    {
        return match (true) {
            $text === NotSet::Value => null,
            $text instanceof \BackedEnum => (string) $text->value,
            default => self::text($name, $text, 'Give a value, or leave it out.'),
        };
    }

    /**
     * Returns the texts of a filter, or null if it is not set. An empty list would let everything
     * through.
     *
     * @param array<array-key, mixed>|NotSet $texts
     * @return non-empty-list<string>|null
     * @throws \InvalidArgumentException If there is none, or one is no text or blank
     */
    public static function filterTexts(string $name, array|NotSet $texts): ?array
    {
        if ($texts === NotSet::Value) {
            return null;
        }
        $checked = [];
        foreach (self::texts($name, $texts) as $index => $text) {
            $checked[] = self::text("{$name}[{$index}]", $text);
        }

        return $checked === []
            ? throw new \InvalidArgumentException(
                "{$name} is an empty list, which names nothing to look for. "
                    . 'Leave it out to get all.',
            )
            : $checked;
    }

    /**
     * Returns a list of objects of one class.
     *
     * @template T of object
     * @param class-string<T> $class
     * @param array<array-key, mixed> $models
     * @return list<T>
     * @throws \InvalidArgumentException If it is something else
     */
    public static function models(string $name, string $class, array $models): array
    {
        $checked = [];
        foreach (self::list($name, $models) as $index => $model) {
            $checked[] = $model instanceof $class
                ? $model
                : throw self::isNot("a {$class}", "{$name}[{$index}]", $model);
        }

        return $checked;
    }

    /**
     * Returns the seconds that the API waits for a result.
     *
     * @throws \InvalidArgumentException If the API doesn't take them
     */
    public static function wait(string $name, float $seconds): float
    {
        return $seconds >= 0.0 && $seconds <= 60.0
            ? $seconds
            : throw new \InvalidArgumentException("{$name} is not between 0 and 60 seconds.");
    }

    /**
     * Returns a credential that is sent in a header.
     *
     * @throws \InvalidArgumentException If it is empty, a header can't hold it, or it is the text
     *     form of a Secret
     */
    public static function token(string $name, #[\SensitiveParameter] string $token): Secret
    {
        if (preg_match('/\A[!-~]+\z/', $token) !== 1) {
            throw new \InvalidArgumentException(
                "{$name} is empty, or has a character that a header cannot hold, such as a space or"
                    . ' a line break.',
            );
        }
        $secret = new Secret($token);

        return $token === (string) $secret
            ? throw new \InvalidArgumentException(
                "{$name} is the text form of a Secret. Pass what its method reveal() returns.",
            )
            : $secret;
    }

    private static function isNot(
        string $expected,
        string $name,
        mixed $value,
    ): \InvalidArgumentException {
        $type = get_debug_type($value);

        return new \InvalidArgumentException(
            "{$name} is a value of the type {$type}, and not {$expected}.",
        );
    }
}
