<?php

declare(strict_types=1);

namespace Permit\AuthZen;

use Permit\Internal\Arguments;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Model;
use Permit\NotSet;

/**
 * A resource, in the words of AuthZEN: one object, or a whole type.
 *
 * Name the tenant. The client does not add its default tenant here. For an evaluation without a
 * tenant, the PDP container ignores the roles that the subject has in a tenant, and can ignore
 * those on the object too. The cloud PDP decides in the tenant `default`.
 *
 * A resource that {@see \Permit\Service\AuthZenService::searchResources()} finds has no tenant. To
 * evaluate it, create one with the same type and ID, and the tenant.
 */
final readonly class AuthZenResource extends Model
{
    protected const array HIDDEN = ['properties'];

    /** AuthZEN has no field for the tenant, so the PDP reads it from this property. */
    private const string TENANT = 'tenant';

    public string $type;

    /** The key of the object, or null for the whole type. */
    public ?string $id;

    /** The key of the tenant, or null if the resource names none. */
    public ?string $tenant;

    /** @var array<array-key, mixed> */
    public array $properties;

    /**
     * An argument that is null throws a \TypeError. Without its ID, one object would be the whole
     * type.
     *
     * @param string $type The key of the resource type, such as `document`
     * @param string|NotSet $id The key of the object, which is sent unchanged. Without it, the
     *     question is about the whole type.
     * @param string|NotSet $tenant The key of the tenant to decide in. Take it from your own data
     *     and not from the request of a user, because the PDP does not compare it with the tenant
     *     of the stored object.
     * @param array<array-key, mixed> $properties The PDP reads them as the attributes of the
     *     object. In the PDP container, they win over the stored attributes of the same name, and
     *     two maps under one name are merged. One with the name `tenant` is refused, because the
     *     PDP would take it for the tenant.
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, the type has a
     *     colon, a property has the name `tenant`, or the properties have too many levels
     */
    public function __construct(
        string $type,
        string|NotSet $id = NotSet::Value,
        string|NotSet $tenant = NotSet::Value,
        #[\SensitiveParameter]
        array $properties = [],
    ) {
        if (str_contains(Arguments::text('resource type', $type), ':')) {
            throw new \InvalidArgumentException(
                'The resource type has a colon. Give the ID as its own argument.',
            );
        }
        $this->type = $type;
        $this->id = $id === NotSet::Value ? null : Arguments::text('resource ID', $id);
        $this->tenant = $tenant === NotSet::Value ? null : Arguments::text('tenant', $tenant);
        if (\array_key_exists(self::TENANT, $properties)) {
            throw new \InvalidArgumentException(
                'The properties have a tenant. Leave it out, and give the tenant as its own'
                    . ' argument.',
            );
        }
        $this->properties = Write::copy('resource properties', $properties);
    }

    /**
     * Reads an object that a search found. A stored attribute with the name `tenant` is left out,
     * because an evaluation would take it for the tenant to decide in.
     *
     * @internal
     */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);
        $type = $in->required('type', Read::string(...));
        $id = $in->required('id', Read::string(...));
        $properties = $in->optional('properties', Read::object(...)) ?? [];
        unset($properties[self::TENANT]);
        try {
            return new self($type, $id, properties: $properties);
        } catch (\InvalidArgumentException) {
            throw InvalidReply::at($path, 'has a type or an ID that names nothing');
        }
    }

    /** @internal */
    public function wire(): array
    {
        $tenant = $this->tenant === null ? [] : [self::TENANT => $this->tenant];

        return [
            'type' => $this->type,
            'id' => $this->id ?? NotSet::Value,
            'properties' => Write::unlessEmpty($tenant + $this->properties),
        ];
    }
}
