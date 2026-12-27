<?php

declare(strict_types=1);

// Groups two actions of a resource. A role with the permission document:manage may then do both.
// The environment has the resource document with the actions read and write, and without an action
// group manage. Set PERMIT_API_KEY.

use Permit\Model\ResourceActionGroupCreate;
use Permit\Model\ResourceActionGroupUpdate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$groups = (new Permit())->resourceActionGroups();
$manage = $groups->create(
    'document',
    new ResourceActionGroupCreate('manage', 'Manage', actions: ['read', 'write']),
);

try {
    echo "{$manage->key} stands for ", implode(' and ', $manage->actions), "\n";

    // The new list replaces the old one.
    $manage = $groups->update('document', 'manage', new ResourceActionGroupUpdate(['write']));
    echo 'Now it stands for ', implode(' and ', $manage->actions), "\n";
} finally {
    // This also takes the permission document:manage from the roles that have it.
    $groups->delete('document', 'manage');
}

// Output:
// manage stands for read and write
// Now it stands for write
