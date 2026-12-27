<?php

declare(strict_types=1);

// Asks the PDP in the words of AuthZEN. The user alice has the role viewer in the tenant
// engineering, which may read documents. Set PERMIT_API_KEY, and PERMIT_PDP_URL if the PDP is not
// at http://localhost:7766.

use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$alice = new AuthZenSubject('user', 'alice');
// Always name the tenant, because these questions do not use the default tenant of the client.
$report = new AuthZenResource('document', 'report-7', tenant: 'engineering');

[$read, $write] = $permit->authZen()->evaluations([
    new AuthZenEvaluation($alice, 'read', $report),
    new AuthZenEvaluation($alice, 'write', $report),
]);

// A decision is an object, which is always true in an if. Ask for $allowed.
echo 'read: ', $read->allowed ? 'allowed' : 'denied', "\n";
echo 'write: ', $write->allowed ? 'allowed' : 'denied', "\n";

// Output:
// read: allowed
// write: denied
