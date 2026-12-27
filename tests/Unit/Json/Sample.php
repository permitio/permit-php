<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\Write;
use Permit\Model;
use Permit\NotSet;
use Permit\ProxyConfigSecret;
use Permit\Secret;

/** A model with the kinds of fields that the generated ones have. */
final readonly class Sample extends Model
{
    protected const array HIDDEN = ['attributes', 'email', 'secret'];

    /**
     * @param array<array-key, mixed>|NotSet $attributes
     * @param list<Sample>|null $parts
     */
    public function __construct(
        public string $key,
        public string|NotSet|null $email = NotSet::Value,
        public array|NotSet $attributes = NotSet::Value,
        public SampleKind|string|null $kind = null,
        public Secret|ProxyConfigSecret|null $secret = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?array $parts = null,
    ) {}

    public function wire(): array
    {
        return [
            'attributes' => Write::map('attributes', $this->attributes),
            'created_at' => $this->createdAt?->format('Y-m-d\TH:i:s.uP') ?? NotSet::Value,
            'email' => $this->email,
            'key' => $this->key,
            'kind' => $this->kind ?? NotSet::Value,
            'parts' => Write::list('parts', $this->parts) ?? NotSet::Value,
            'secret' => $this->secret ?? NotSet::Value,
        ];
    }
}
