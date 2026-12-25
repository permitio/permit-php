<?php

declare(strict_types=1);

// Creates a tenant for a new customer, and adds its first user. The environment has no tenant acme
// and no user carol yet. Set PERMIT_API_KEY.

use Permit\Model\TenantCreate;
use Permit\Model\UserCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$tenants = (new Permit())->tenants();
// Throws a ConflictException if there is already a tenant with this key.
$acme = $tenants->create(new TenantCreate('acme', 'Acme Inc', attributes: ['tier' => 'gold']));

try {
    echo "Created the tenant {$acme->key}\n";
    $tenants->addUser('acme', new UserCreate('carol', email: 'carol@example.com'));
    foreach ($tenants->allTenantUsers('acme') as $user) {
        echo "{$user->key} belongs to {$acme->name}\n";
    }
    // This also deletes carol from the environment, because she belongs to no other tenant.
    $tenants->removeUser('acme', 'carol');
} finally {
    // Deletes the tenant with all data that belongs to it.
    $tenants->delete('acme');
}

// Output:
// Created the tenant acme
// carol belongs to Acme Inc
