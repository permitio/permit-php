<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The audit logs of an environment, which record the decisions of its PDPs. A decision appears here
 * some time after the PDP made it.
 *
 * An audit log holds what the application sent to the PDP, such as the attributes of a user. Its
 * text form leaves these values out, and still shows keys.
 */
final readonly class AuditLogsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
