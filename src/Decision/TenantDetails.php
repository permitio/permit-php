<?php

declare(strict_types=1);

namespace Permit\Decision;

use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Model;

/** A tenant, as the PDP knows it. */
final readonly class TenantDetails extends Model
{
    protected const array HIDDEN = ['attributes'];

    /**
     * @internal
     *
     * @param string $key The key of the tenant
     * @param array<array-key, mixed> $attributes
     */
    public function __construct(
        public string $key,
        #[\SensitiveParameter]
        public array $attributes,
    ) {}

    /** @internal */
    public static function read(#[\SensitiveParameter] mixed $value, string $path): self
    {
        $in = Read::fields($value, $path);

        return new self(
            $in->required('key', Read::string(...)),
            $in->optional('attributes', Read::object(...)) ?? [],
        );
    }

    /** @internal */
    public function wire(): array
    {
        return ['key' => $this->key, 'attributes' => Write::object($this->attributes)];
    }
}
