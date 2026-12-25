<?php

declare(strict_types=1);

// Creates a project, renames it and deletes it again. Set PERMIT_API_KEY to an API key of the
// organization. The example ends with an error if there is already a project example-billing.

use Permit\Model\ProjectCreate;
use Permit\Model\ProjectUpdate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$projects = (new Permit())->projects();
// Without $initialEnvironments, a new project has the environments dev and production.
$billing = $projects->create(
    new ProjectCreate('example-billing', 'Billing', initialEnvironments: []),
);

try {
    $renamed = $projects->update($billing->key, new ProjectUpdate(name: 'Billing and invoices'));
    echo "The project {$renamed->key} is now called {$renamed->name}\n";
} finally {
    // This deletes the environments of a project too, with all their data.
    $projects->delete($billing->key);
}

// Output:
// The project example-billing is now called Billing and invoices
