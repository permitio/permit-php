<?php

declare(strict_types=1);

// Says that a document can be the parent of a comment. A relationship tuple then connects two
// objects, such as one document and one comment. The environment has the resources document and
// comment, and no relation of comments yet. Set PERMIT_API_KEY.

use Permit\Model\RelationCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$relations = (new Permit())->resourceRelations();
// The relation belongs to the comment, and names the document as its subject.
$parent = $relations->create('comment', new RelationCreate('parent', 'Parent', 'document'));

try {
    echo "Created the relation {$parent->key}\n";

    foreach ($relations->all('comment') as $relation) {
        echo "The {$relation->key} of a comment is a {$relation->subjectResource}\n";
    }
} finally {
    // This also deletes the relationship tuples and the role derivations that use the relation.
    $relations->delete('comment', 'parent');
}

// Output:
// Created the relation parent
// The parent of a comment is a document
