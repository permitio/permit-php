<?php

declare(strict_types=1);

// Creates the configuration of an Element with which admins manage users, and deletes it again. The
// environment has the role admin. Set PERMIT_API_KEY. The configurations are early access.

use Permit\Model\ElementsConfigCreate;
use Permit\Model\ElementsType;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();

$permit->elementsConfigs()->create(new ElementsConfigCreate(
    'members',
    'Members',
    ElementsType::UserManagement,
    settings: [],
    rolesToLevels: ['LEVEL_1' => ['admin']],
));
try {
    // create() does not return the new roles, and get() does.
    $members = $permit->elementsConfigs()->get('members');
    echo "{$members->name} is a {$members->elementsType}\n";
    foreach ($members->rolesToLevels as $level => $roles) {
        foreach ($roles as $role) {
            echo "{$role->key} has {$level}\n";
        }
    }
} finally {
    $permit->elementsConfigs()->delete('members');
}

// Output:
// Members is a user_management
// admin has LEVEL_1
