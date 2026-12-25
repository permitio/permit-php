<?php

declare(strict_types=1);

namespace Permit\AuthZen;

use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Model;

/** The answer of the PDP to an {@see AuthZenEvaluation}. Ask for `$decision->allowed`. */
final readonly class AuthZenDecision extends Model
{
    protected const array HIDDEN = ['context'];

    /**
     * @internal
     *
     * @param bool $allowed True if the PDP allows the action, and false if it denies it
     * @param array<array-key, mixed> $context What the PDP adds to the decision, such as the
     *     reason. It can change with the version of the PDP, so do not decide by it.
     */
    public function __construct(
        public bool $allowed,
        #[\SensitiveParameter]
        public array $context,
    ) {}

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('decision', Read::boolean(...)),
            $in->optional('context', Read::object(...)) ?? [],
        );
    }

    /** @internal */
    public function wire(): array
    {
        return ['decision' => $this->allowed, 'context' => Write::object($this->context)];
    }
}
