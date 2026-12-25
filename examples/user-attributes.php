<?php

declare(strict_types=1);

// Defines an attribute of users, and saves a user with a value for it. The environment has no
// attribute department and no user alice yet. Set PERMIT_API_KEY.

use Permit\Model\AttributeType;
use Permit\Model\ResourceAttributeCreate;
use Permit\Model\UserCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();

$department = $permit->userAttributes()->create(new ResourceAttributeCreate(
    'department',
    AttributeType::String,
    description: 'Where the user works',
));
echo $department->key, ' is a ', $department->type, "\n";

$alice = $permit->users()->create(
    new UserCreate('alice', attributes: ['department' => 'engineering']),
);
echo 'alice has ', json_encode($alice->attributes), "\n";

// Remove what this example made. Before you delete an attribute of your own, change the conditions
// that use it, because a policy reads a deleted attribute as undefined.
$permit->users()->delete('alice');
$permit->userAttributes()->delete('department');

// Output:
// department is a string
// alice has {"department":"engineering"}
