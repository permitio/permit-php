<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Arguments;
use Permit\Internal\Json\Write;

/** One check of {@see Permit::bulkCheck()}. */
final readonly class CheckRequest extends Model
{
    protected const array HIDDEN = ['context'];

    public CheckUser $user;

    public CheckResource $resource;

    public string $action;

    /** @var array<string, mixed> */
    public array $context;

    /**
     * @param CheckUser|string $user The user, or its key
     * @param string $action The key of the action, such as `read`
     * @param CheckResource|string $resource The resource, or a text such as `document` or
     *     `document:budget`
     * @param array<string, mixed> $context What the policy can read about this check. It is merged
     *     with the context of the client, and wins.
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, or the context is a
     *     list or has too many levels
     */
    public function __construct(
        CheckUser|string $user,
        string $action,
        CheckResource|string $resource,
        #[\SensitiveParameter]
        array $context = [],
    ) {
        $this->user = \is_string($user) ? new CheckUser($user) : $user;
        $this->resource = \is_string($resource) ? CheckResource::of($resource) : $resource;
        $this->action = Arguments::text('action', $action);
        $this->context = Write::copied('context', $context);
    }

    /** @internal */
    public function wire(): array
    {
        return [
            'user' => $this->user,
            'action' => $this->action,
            'resource' => $this->resource,
            'context' => Write::unlessEmpty($this->context),
        ];
    }
}
