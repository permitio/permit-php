<?php

declare(strict_types=1);

// Checks what a user may do. The user alice has the role viewer in the tenant engineering, which
// may read documents. Set PERMIT_API_KEY, and PERMIT_PDP_URL if the PDP is not at
// http://localhost:7766.

use Permit\CheckResource;
use Permit\Exception\PermitException;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

// Create one client and keep it, because it holds the connections.
$permit = new Permit();
// Take the tenant from your own data, and not from the request of the user.
$report = new CheckResource('document', 'report-7', tenant: 'engineering');

foreach (['read', 'write'] as $action) {
    try {
        $allowed = $permit->check('alice', $action, $report);
    } catch (PermitException $e) {
        // There is no answer. An application that goes on without one has to deny.
        fwrite(STDERR, "{$e->getMessage()}\n");
        $allowed = false;
    }
    echo $action, ': ', $allowed ? 'allowed' : 'denied', "\n";
}

// One request for several objects. It returns only those that alice may read.
$readable = $permit->filterObjects('alice', 'read', ['report-7', 'report-8'], static fn(
    string $key,
): CheckResource => new CheckResource('document', $key, tenant: 'engineering'));
echo 'alice may read: ', implode(', ', $readable), "\n";

// Output:
// read: allowed
// write: denied
// alice may read: report-7, report-8
