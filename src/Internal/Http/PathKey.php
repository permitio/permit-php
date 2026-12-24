<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

use Permit\Internal\Arguments;

/** @internal A key of the caller in the path of a URL. */
final class PathKey
{
    /**
     * Returns the key as one segment of a path. Refuses a key that a server or a proxy on the way
     * could read as another path.
     *
     * @param string $name What a message calls the key
     * @param bool $strict Refuses more: for the PDP, and for the keys of the project and the
     *     environment
     * @throws \InvalidArgumentException If the key is refused
     */
    public static function encode(string $name, string $key, bool $strict): string
    {
        Arguments::text($name, $key);
        $problem = match (true) {
            preg_match('/(?:\A|\\\\)\.{1,2}(?:\\\\|\z)/', $key) !== 0 => 'a dot segment',
            str_contains($key, '/') => 'a slash',
            preg_match('/\p{Cc}/u', $key) !== 0 => 'a control character',
            $strict && preg_match('/[\\\\?#]|%[0-9A-Fa-f]{2}|;\z/', $key) !== 0
                => 'one of \ ? #, an escape such as %2F, or a semicolon at the end',
            default => null,
        };

        return $problem === null
            ? rawurlencode($key)
            : throw new \InvalidArgumentException(
                "{$name} has {$problem}, which this client does not send.",
            );
    }
}
