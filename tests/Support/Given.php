<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

use Permit\Internal\Json\Fields;
use Permit\Internal\Json\Read;
use Permit\NotSet;

/** The fields of a request model in a wire case, for the generated class RequestModels. */
final readonly class Given
{
    private function __construct(private Fields $in) {}

    public static function of(mixed $value, string $path): self
    {
        return new self(Read::fields($value, $path));
    }

    /**
     * Returns a field that the constructor needs.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T
     */
    public function required(string $name, callable $read): mixed
    {
        return $this->in->required($name, $read);
    }

    /**
     * Returns a field that is sent as null if it has no value.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|null
     */
    public function optional(string $name, callable $read): mixed
    {
        return $this->in->optional($name, $read);
    }

    /**
     * Returns a field that is not set if it is missing.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|NotSet
     */
    public function orNotSet(string $name, callable $read): mixed
    {
        return $this->orDefault($name, $read, NotSet::Value);
    }

    /**
     * Returns a field that has a default if it is missing.
     *
     * @template T
     * @template D
     * @param callable(mixed, string): T $read
     * @param D $default
     * @return T|D
     */
    public function orDefault(string $name, callable $read, mixed $default): mixed
    {
        // @phpstan-ignore return.type (null has to reach the constructor, which takes or refuses it)
        return \array_key_exists($name, $this->in->all())
            ? $this->in->optional($name, $read)
            : $default;
    }

    /**
     * Returns a field for which null means that it is left out.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T|null
     * @throws Unsupported If the case sends null
     */
    public function leftOut(string $name, callable $read): mixed
    {
        $value = $this->in->optional($name, $read);
        if ($value === null && \array_key_exists($name, $this->in->all())) {
            throw new Unsupported('null_left_out');
        }

        return $value;
    }
}
