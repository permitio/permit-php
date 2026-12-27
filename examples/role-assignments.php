<?php

declare(strict_types=1);

// Gives a user one role in a tenant and another on one document, and takes both away again. The
// environment has the user bob, the tenant engineering, the document report-7 in it, the tenant
// role viewer, and the role reviewer of the resource document. Set PERMIT_API_KEY.

use Permit\Filter\RoleAssignmentFilter;
use Permit\Model\RoleAssignmentCreate;
use Permit\Model\RoleAssignmentRemove;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$assignments = $permit->roleAssignments();

// One request for several assignments. It assigns all of them or none.
$report = $assignments->bulkAssign([
    new RoleAssignmentCreate('viewer', 'bob', tenant: 'engineering'),
    new RoleAssignmentCreate('reviewer', 'bob', 'document:report-7', 'engineering'),
]);
echo "New: {$report->assignmentsCreated}\n";

$assignments->unassign(new RoleAssignmentRemove('viewer', 'bob', 'engineering'));

// Without the filter, this would read the assignments of all users.
foreach ($assignments->all(new RoleAssignmentFilter(users: ['bob'])) as $held) {
    echo "bob is {$held->role} of {$held->resourceInstance}\n";
}

$assignments->unassign(
    new RoleAssignmentRemove('reviewer', 'bob', 'engineering', 'document:report-7'),
);

// Output:
// New: 2
// bob is reviewer of document:report-7
