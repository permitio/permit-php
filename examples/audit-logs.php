<?php

declare(strict_types=1);

// Shows what the user bob was denied in the last day, with the newest first. Set PERMIT_API_KEY.
// A decision appears in the audit logs some time after the PDP made it.

use Permit\Filter\AuditLogFilter;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$denied = new AuditLogFilter(
    users: ['bob'],
    decision: false,
    from: new DateTimeImmutable('-1 day'),
);

// One page is enough here. all() reads the older ones too.
foreach ($permit->auditLogs()->list($denied) as $log) {
    // The API also finds other users, such as bobby.
    if ($log->userKey === 'bob') {
        echo "bob may not {$log->action} a {$log->resourceType}\n";
    }
}

// Output:
// bob may not write a document
