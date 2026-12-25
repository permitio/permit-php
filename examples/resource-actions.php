<?php

declare(strict_types=1);

// Adds an action to a resource, and finds it by its attribute. The environment has the resource
// document without an action share, and no other action of it has the attribute risk. Set
// PERMIT_API_KEY.

use Permit\Filter\ResourceActionFilter;
use Permit\Model\ResourceActionCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$actions = (new Permit())->resourceActions();
$share = $actions->create(
    'document',
    new ResourceActionCreate('share', 'Share', attributes: ['risk' => 'high']),
);

try {
    // Nobody may do a new action until a role or a condition set rule permits it.
    echo "A role needs the permission {$share->permissionName}\n";

    foreach ($actions->all('document', new ResourceActionFilter(['risk' => 'high'])) as $action) {
        echo "{$action->name} has a high risk\n";
    }
} finally {
    // This also takes the permission from the roles that have it.
    $actions->delete('document', 'share');
}

// Output:
// A role needs the permission document:share
// Share has a high risk
