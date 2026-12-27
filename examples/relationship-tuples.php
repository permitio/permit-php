<?php

declare(strict_types=1);

// Puts a document into a folder, and lists what the folder holds. The resource document has the
// relation parent to the resource folder, and the environment has the tenant engineering. Set
// PERMIT_API_KEY.

use Permit\Filter\RelationshipTupleFilter;
use Permit\Model\RelationshipTupleCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$tuples = $permit->relationshipTuples();

// The folder and the document do not exist yet, so the API creates both in this tenant.
$tuples->create(new RelationshipTupleCreate(
    'folder:drafts',
    'parent',
    'document:draft-1',
    tenant: 'engineering',
));

$inFolder = new RelationshipTupleFilter(subject: 'folder:drafts');
foreach ($tuples->all($inFolder) as $tuple) {
    echo $tuple->objectKey, ' is in ', $tuple->subject, "\n";
}

// This deletes the tuple too. To delete only the tuple, use $tuples->delete().
$permit->resourceInstances()->bulkDelete(['folder:drafts', 'document:draft-1']);

// Output:
// document:draft-1 is in folder:drafts
