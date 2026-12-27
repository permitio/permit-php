<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Arguments;
use Permit\Internal\Json\Write;

/**
 * What a permission check is about: one object, or a whole resource type. A text such as `document`
 * or `document:budget` does the same as {@see CheckResource::of()}.
 *
 * The attributes count for this call only, as those of a {@see CheckUser} do.
 */
final readonly class CheckResource extends Model
{
    protected const array HIDDEN = ['attributes', 'context'];

    public string $type;

    /** The key of the object, or null for the whole type. */
    public ?string $key;

    /** The key of the tenant, or null for the default tenant of the client. */
    public ?string $tenant;

    /** @var array<string, mixed> */
    public array $attributes;

    /** @var array<string, mixed> */
    public array $context;

    /**
     * An argument that is null throws a \TypeError. Without its key, one object would be the whole
     * type, and without its tenant, it would be in the default one.
     *
     * @param string $type The key of the resource type, such as `document`
     * @param string|NotSet $key The key of the object, which is sent unchanged. Without it, the
     *     check is about the whole type.
     * @param string|NotSet $tenant The key of the tenant to decide in. Without it, that is the
     *     default tenant of the client. Take it from your own data and not from the request of a
     *     user, because the PDP does not compare it with the tenant of the stored object.
     * @param array<string, mixed> $attributes What the rules can read, by name
     * @param array<string, mixed> $context What your own policy code can read about the resource.
     *     The client adds the tenant, unless there is one.
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, the type has a
     *     colon, or the attributes or the context are a list or have too many levels
     */
    public function __construct(
        string $type,
        string|NotSet $key = NotSet::Value,
        string|NotSet $tenant = NotSet::Value,
        #[\SensitiveParameter]
        array $attributes = [],
        #[\SensitiveParameter]
        array $context = [],
    ) {
        if (str_contains(Arguments::text('resource type', $type), ':')) {
            throw new \InvalidArgumentException(
                'The resource type has a colon. Give the key as its own argument, or use'
                    . ' CheckResource::of() for a text such as document:budget.',
            );
        }
        $this->type = $type;
        $this->key = $key === NotSet::Value ? null : Arguments::text('resource key', $key);
        $this->tenant = $tenant === NotSet::Value ? null : Arguments::text('tenant', $tenant);
        $this->attributes = Write::copied('resource attributes', $attributes);
        $this->context = Write::copied('resource context', $context);
    }

    /**
     * Reads a text such as `document`, for the whole type, or `document:budget`, for one object.
     * The key can have more colons.
     *
     * @param string $text The key of the type. For one object, a colon and its key follow.
     * @throws \InvalidArgumentException If the type or the key is blank or not valid UTF-8
     */
    public static function of(string $text): self
    {
        $parts = explode(':', $text, 2);

        return new self($parts[0], $parts[1] ?? NotSet::Value);
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'type' => $this->type,
            'key' => $this->key ?? NotSet::Value,
            'tenant' => $this->tenant ?? NotSet::Value,
            'attributes' => Write::unlessEmpty($this->attributes),
            'context' => Write::unlessEmpty($this->context),
        ];
    }
}
