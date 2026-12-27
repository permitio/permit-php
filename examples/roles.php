<?php

declare(strict_types=1);

// Creates a role that may read documents, and lets it read folders too. The environment has the
// resources document and folder with an action read. Set PERMIT_API_KEY.

use Permit\Model\RoleCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$auditor = $permit->roles()->create(
    new RoleCreate('auditor', 'Auditor', permissions: ['document:read']),
);

try {
    echo "{$auditor->key} has ", implode(', ', $auditor->permissions ?? []), "\n";

    // Adds to the permissions. An update would replace them.
    $auditor = $permit->roles()->assignPermissions('auditor', ['folder:read']);
    $permissions = $auditor->permissions ?? [];
    // The API returns them in any order.
    sort($permissions);
    echo 'Now it has ', implode(', ', $permissions), "\n";
} finally {
    $permit->roles()->delete('auditor');
}

// Output:
// auditor has document:read
// Now it has document:read, folder:read
