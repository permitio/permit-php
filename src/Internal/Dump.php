<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\NotSet;

/** @internal What var_dump() and print_r() show of an object that holds personal data. */
final class Dump
{
    /**
     * Returns the fields that are set, with "[REDACTED]" in place of a hidden one that is not
     * empty.
     *
     * @param array<array-key, mixed> $fields
     * @return array<array-key, mixed>
     */
    public static function of(#[\SensitiveParameter] array $fields, string $hidden): array
    {
        $shown = array_filter($fields, static fn(mixed $value): bool => $value !== NotSet::Value);
        if (($shown[$hidden] ?? []) !== []) {
            $shown[$hidden] = Redactor::HIDDEN;
        }

        return $shown;
    }
}
