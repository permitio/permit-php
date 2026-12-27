<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

/** @internal A reply without the documented form. The message names the place, never a value. */
final class InvalidReply extends \RuntimeException
{
    private const int MAX_PLACE = 200;

    /** @param string $path The place in the reply, with * for a name that comes from the data */
    public static function at(string $path, string $problem): self
    {
        $place = \strlen($path) > self::MAX_PLACE
            ? substr($path, 0, self::MAX_PLACE - 3) . '...'
            : $path;

        return new self("{$place} {$problem}");
    }
}
