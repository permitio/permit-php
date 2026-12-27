<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Model;

/** A role assignment that the PDP container holds. */
final readonly class LocalRoleAssignment extends Model
{
    /**
     * @internal
     *
     * @param string $user The key of the user
     * @param string $role The key of the role
     * @param string $tenant The key of the tenant
     * @param string|null $resourceInstance The object that the role is assigned on, such as
     *     `document:budget`, or null for a role in the tenant
     */
    public function __construct(
        public string $user,
        public string $role,
        public string $tenant,
        public ?string $resourceInstance,
    ) {}

    /** @internal */
    public static function read(mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('user', Read::string(...)),
            $in->required('role', Read::string(...)),
            $in->required('tenant', Read::string(...)),
            $in->optional('resource_instance', Read::string(...)),
        );
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'user' => $this->user,
            'role' => $this->role,
            'tenant' => $this->tenant,
            'resource_instance' => $this->resourceInstance,
        ];
    }
}
