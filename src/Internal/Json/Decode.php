<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

/** @internal Reads the body of a reply. */
final class Decode
{
    private const int MAX_LEVELS = 512;

    /**
     * Returns the value of a body. An object is a stdClass, and an integer of more than 64 bits is
     * a text with its digits.
     *
     * @throws InvalidReply If the body is not one JSON value, or an object has a name twice
     */
    public static function body(#[\SensitiveParameter] string $body): mixed
    {
        if ($body === '') {
            throw new InvalidReply('the body is empty');
        }
        try {
            $flags = JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING;
            $value = json_decode($body, false, self::MAX_LEVELS, $flags);
        } catch (\JsonException) {
            throw new InvalidReply('the body is not valid JSON, or has more than 512 levels');
        }

        return Names::twice($body)
            ? throw new InvalidReply('an object in the body has a name twice')
            : $value;
    }
}
