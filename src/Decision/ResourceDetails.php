<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Model;

/** One object, as the PDP knows it. */
final readonly class ResourceDetails extends Model
{
    protected const array HIDDEN = ['attributes'];

    /**
     * @internal
     *
     * @param string $type The key of the resource type, such as `document`
     * @param string $key The key of the object
     * @param array<array-key, mixed> $attributes
     */
    public function __construct(
        public string $type,
        public string $key,
        #[\SensitiveParameter]
        public array $attributes,
    ) {}

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('type', Read::string(...)),
            $in->required('key', Read::string(...)),
            $in->optional('attributes', Read::object(...)) ?? [],
        );
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'type' => $this->type,
            'key' => $this->key,
            'attributes' => Write::object($this->attributes),
        ];
    }
}
