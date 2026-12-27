<?php

declare(strict_types=1);

// Creates a group whose members can review one document. Use an environment for tests that has no
// group support yet. It needs the tenant engineering, the user bob, the role reviewer of the
// resource document, and the document report-7. Set PERMIT_API_KEY.

use Permit\Filter\GroupFilter;
use Permit\Model\GroupAddRole;
use Permit\Model\GroupAssignUser;
use Permit\Model\GroupCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$groups = $permit->groups();

$groups->create(new GroupCreate('support', 'engineering'));
$groups->assignRoleToGroup('support', new GroupAddRole(
    role: 'reviewer',
    resourceInstance: 'report-7',
    resource: 'document',
    tenant: 'engineering',
));
// Bob gets the role now, and loses it when he leaves the group.
$groups->assignUserToGroup('bob', 'support', new GroupAssignUser('engineering'));

foreach ($groups->all(new GroupFilter(tenant: 'engineering', search: 'support')) as $group) {
    echo $group->groupInstanceKey, ' in ', $group->groupTenant, "\n";
}

// Remove what this example made. The members of a deleted group lose its roles.
$groups->delete('support');

// Output:
// support in engineering
