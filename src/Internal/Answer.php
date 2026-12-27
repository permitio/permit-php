<?php

declare(strict_types=1);

namespace Permit\Internal;

/**
 * The value of a reply, for a call whose status means something too.
 *
 * @internal
 *
 * @template-covariant T
 */
final readonly class Answer
{
    /** @param T $value */
    public function __construct(
        public int $status,
        #[\SensitiveParameter]
        public mixed $value,
    ) {}
}
