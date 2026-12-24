<?php

declare(strict_types=1);

// Saves a user when they log in, and gives them a role in a tenant. Use an environment for tests,
// because this deletes the user carol at the end. It needs the tenant engineering and the role
// viewer. Set PERMIT_API_KEY.

use Permit\Model\UserCreate;
use Permit\Model\UserRoleCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$users = $permit->users();

// Creates the user, or updates the one with this key.
$saved = $users->sync(new UserCreate('carol', email: 'carol@example.com'));
echo $saved->created ? 'carol is new' : 'carol is back', "\n";

try {
    $users->assignRole('carol', new UserRoleCreate('viewer', tenant: 'engineering'));
    foreach ($users->getAssignedRoles('carol') as $held) {
        echo "{$held->role} in {$held->tenant}\n";
    }
} finally {
    // This removes the roles of the user too.
    $users->delete('carol');
}

// Output:
// carol is new
// viewer in engineering
