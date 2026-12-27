<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Arguments;
use Permit\Internal\Json\Write;

/**
 * The user of a permission check. A text with the key does the same as a user with only a key.
 *
 * The attributes count for this call only, and Permit does not store them. In the PDP container,
 * they win over the stored attributes of the same name. Two maps under one name are merged at every
 * depth, and any other value replaces the stored one.
 */
final readonly class CheckUser extends Model
{
    protected const array HIDDEN = ['attributes', 'email', 'firstName', 'lastName'];

    public string $key;

    /** @var array<string, mixed> */
    public array $attributes;

    /**
     * @param string $key The key of the user, which is sent unchanged
     * @param array<string, mixed> $attributes What the rules can read, by name. Send an ID with
     *     more than 18 digits as a text.
     * @param string|null $email Only your own policy code can read the email and the names. To
     *     change the email that attribute-based rules read, update the user in Permit. Null is left
     *     out.
     * @param string|null $firstName The first name. Null is left out.
     * @param string|null $lastName The last name. Null is left out.
     * @throws \InvalidArgumentException If the key is blank or not valid UTF-8, or the attributes
     *     are a list or have too many levels
     */
    public function __construct(
        string $key,
        #[\SensitiveParameter]
        array $attributes = [],
        #[\SensitiveParameter]
        public ?string $email = null,
        #[\SensitiveParameter]
        public ?string $firstName = null,
        #[\SensitiveParameter]
        public ?string $lastName = null,
    ) {
        $this->key = Arguments::text('user key', $key);
        $this->attributes = Write::copied('user attributes', $attributes);
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'key' => $this->key,
            'attributes' => Write::unlessEmpty($this->attributes),
            'email' => $this->email ?? NotSet::Value,
            'first_name' => $this->firstName ?? NotSet::Value,
            'last_name' => $this->lastName ?? NotSet::Value,
        ];
    }
}
