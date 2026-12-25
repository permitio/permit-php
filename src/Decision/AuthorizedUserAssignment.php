<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Model;

/** A role that allows an action to a user. */
final readonly class AuthorizedUserAssignment extends Model
{
    /**
     * @internal
     *
     * @param string $user The key of the user
     * @param string $tenant The key of the tenant that the call asked about
     * @param string $resource What the role is assigned on: an object such as `document:budget`, or
     *     a tenant such as `__tenant:acme`. For an attribute-based rule, it is the key of the
     *     resource set.
     * @param string $role The role on an object, such as `document#editor`, or in a tenant, such as
     *     `editor`. The cloud PDP writes the second as `__tenant#editor`. For an attribute-based
     *     rule, it is the key of the user set.
     */
    public function __construct(
        public string $user,
        public string $tenant,
        public string $resource,
        public string $role,
    ) {}

    /** @internal */
    public static function read(mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('user', Read::string(...)),
            $in->required('tenant', Read::string(...)),
            $in->required('resource', Read::string(...)),
            $in->required('role', Read::string(...)),
        );
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'user' => $this->user,
            'tenant' => $this->tenant,
            'resource' => $this->resource,
            'role' => $this->role,
        ];
    }
}
