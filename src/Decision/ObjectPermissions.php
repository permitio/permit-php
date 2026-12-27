<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Model;

/** What a user may do in one tenant, or on one object. */
final readonly class ObjectPermissions extends Model
{
    /** @internal */
    public function __construct(
        /** The tenant, or the tenant of the object. Null if the reply does not name it. */
        public ?TenantDetails $tenant,
        /**
         * The object, or null for the permissions in a tenant. It can also be null for an object on
         * which only attribute-based rules allow something.
         */
        public ?ResourceDetails $resource,
        /**
         * What the user may do, each with its resource type, such as `document:read`.
         *
         * @var list<string>
         */
        public array $permissions,
        /**
         * The keys of the roles in the tenant or on the object. The cloud PDP can write a tenant
         * role as `__tenant#viewer`.
         *
         * @var list<string>
         */
        public array $roles,
    ) {}

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->optional('tenant', TenantDetails::read(...)),
            $in->optional('resource', ResourceDetails::read(...)),
            $in->required('permissions', Read::listOf(Read::string(...))),
            $in->optional('roles', Read::listOf(Read::string(...))) ?? [],
        );
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'tenant' => $this->tenant,
            'resource' => $this->resource,
            'permissions' => $this->permissions,
            'roles' => $this->roles,
        ];
    }
}
