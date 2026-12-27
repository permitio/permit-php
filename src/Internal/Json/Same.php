<?php

declare(strict_types=1);

namespace Permit\Internal\Json;

use Permit\Model;
use Permit\ProxyConfigSecret;
use Permit\Secret;

/** @internal Compares values as JSON does: strictly, and without the order of names. */
final class Same
{
    public static function values(
        #[\SensitiveParameter]
        mixed $a,
        #[\SensitiveParameter]
        mixed $b,
    ): bool {
        $a = $a instanceof \BackedEnum ? $a->value : $a;
        $b = $b instanceof \BackedEnum ? $b->value : $b;

        return match (true) {
            \is_array($a) && \is_array($b) => self::arrays($a, $b),
            $a instanceof \stdClass && $b instanceof \stdClass
                => self::arrays((array) $a, (array) $b),
            $a instanceof Model && $b instanceof Model => $a->equals($b),
            $a instanceof Secret && $b instanceof Secret => $a->equals($b),
            $a instanceof ProxyConfigSecret && $b instanceof ProxyConfigSecret => $a->equals($b),
            default => $a === $b,
        };
    }

    /**
     * @param array<array-key, mixed> $a
     * @param array<array-key, mixed> $b
     */
    private static function arrays(
        #[\SensitiveParameter]
        array $a,
        #[\SensitiveParameter]
        array $b,
    ): bool {
        if (\count($a) !== \count($b) || array_is_list($a) !== array_is_list($b)) {
            return false;
        }
        foreach ($a as $name => $value) {
            if (!\array_key_exists($name, $b) || !self::values($value, $b[$name])) {
                return false;
            }
        }

        return true;
    }
}
