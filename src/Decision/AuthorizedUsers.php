<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Model;

/** The users who may do an action on a resource. */
final readonly class AuthorizedUsers extends Model
{
    /**
     * @internal
     *
     * @param string $resource What the PDP decided about: an object such as `document:budget`, or a
     *     type such as `document:*`
     * @param string $tenant The key of the tenant that it decided in
     * @param list<AuthorizedUser> $users Empty if the PDP finds nobody
     */
    public function __construct(
        public string $resource,
        public string $tenant,
        public array $users,
    ) {}

    /**
     * Leaves out a user without an assignment, because nothing allows the action to that user.
     *
     * @internal
     */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);
        $resource = $in->required('resource', Read::string(...));
        $tenant = $in->required('tenant', Read::string(...));
        $assignments = Read::mapOf(Read::listOf(AuthorizedUserAssignment::read(...)));
        $users = [];
        foreach ($in->required('users', $assignments) as $key => $ofUser) {
            if ($ofUser !== []) {
                $users[] = new AuthorizedUser((string) $key, $ofUser);
            }
        }

        return new self($resource, $tenant, $users);
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'resource' => $this->resource,
            'tenant' => $this->tenant,
            'users' => (object) array_column($this->users, 'assignments', 'key'),
        ];
    }
}
