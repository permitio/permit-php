<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Model;

/** A user who may do an action, and what allows it. */
final readonly class AuthorizedUser extends Model
{
    /**
     * @internal
     *
     * @param string $key The key of the user
     * @param non-empty-list<AuthorizedUserAssignment> $assignments What allows the action
     */
    public function __construct(public string $key, public array $assignments) {}

    /** @internal */
    public function wire(): array
    {
        return ['key' => $this->key, 'assignments' => $this->assignments];
    }
}
