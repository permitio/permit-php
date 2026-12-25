<?php

declare(strict_types=1);

// Creates a role on single documents, and gives it to the owner of the folder too. The environment
// has the resource document with the actions read and write, the role owner of the resource folder,
// and the relation parent from a document to its folder. Set PERMIT_API_KEY.

use Permit\Model\DerivedRoleRuleCreate;
use Permit\Model\ResourceRoleCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$editor = $permit->resourceRoles()->create(
    'document',
    new ResourceRoleCreate('editor', 'Editor', permissions: ['read', 'write']),
);

try {
    echo "Created the role {$editor->key}\n";

    $rule = $permit->resourceRoles()->createRoleDerivation(
        'document',
        'editor',
        new DerivedRoleRuleCreate('owner', 'folder', 'parent'),
    );
    echo "The {$rule->role} of a {$rule->onResource} gets it on documents\n";
} finally {
    // This deletes the derivation too.
    $permit->resourceRoles()->delete('document', 'editor');
}

// Output:
// Created the role editor
// The owner of a folder gets it on documents
