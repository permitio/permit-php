<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Model;

/** A user who may do an action, and what allows it. */
final readonly class AuthorizedUser extends Model
{
    /** @internal */
    public function __construct(
        /** The key of the user. */
        public string $key,
        /**
         * What allows the action.
         *
         * @var non-empty-list<AuthorizedUserAssignment>
         */
        public array $assignments,
    ) {}

    /** @internal */
    public function wire(): array
    {
        return ['key' => $this->key, 'assignments' => $this->assignments];
    }
}
