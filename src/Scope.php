<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Http\PathKey;

/** The project and the environment that calls work on. Each is a key or an ID. */
final readonly class Scope
{
    /**
     * @param string|null $project Null only in the scope of an API key for an organization
     * @param string|null $environment Null if no call needs an environment
     * @throws \InvalidArgumentException If a key is blank or can't be a part of a URL
     */
    public function __construct(public ?string $project, public ?string $environment = null)
    {
        foreach (['project' => $project, 'environment' => $environment] as $name => $key) {
            if ($key !== null) {
                PathKey::encode($name, $key, strict: true);
            }
        }
    }
}
