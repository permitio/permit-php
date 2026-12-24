<?php

declare(strict_types=1);

namespace Permit\AuthZen;

use Permit\Internal\Arguments;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Model;

/**
 * Who acts, in the words of AuthZEN. For Permit it is a user, and its ID is the key of the user.
 */
final readonly class AuthZenSubject extends Model
{
    protected const array HIDDEN = ['properties'];

    /**
     * @param string $type The type, such as `user`
     * @param string $id The key of the user, which is sent unchanged
     * @param array<array-key, mixed> $properties The PDP reads `first_name`, `last_name` and
     *     `email` as those of the user, and the others as attributes of the user. Only your own
     *     policy code can read these three. In the PDP container, the attributes win over the
     *     stored ones of the same name, and two maps under one name are merged.
     * @throws \InvalidArgumentException If the type or the ID is blank or not valid UTF-8
     */
    public function __construct(
        public string $type,
        public string $id,
        #[\SensitiveParameter]
        public array $properties = [],
    ) {
        Arguments::text('subject type', $type);
        Arguments::text('subject ID', $id);
    }

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);
        $type = $in->required('type', Read::string(...));
        $id = $in->required('id', Read::string(...));
        try {
            return new self($type, $id, $in->optional('properties', Read::object(...)) ?? []);
        } catch (\InvalidArgumentException) {
            throw InvalidReply::at($path, 'has a type or an ID that names nothing');
        }
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'properties' => Write::unlessEmpty($this->properties),
        ];
    }
}
