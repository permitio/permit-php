<?php

declare(strict_types=1);

// Defines an attribute of documents, which a condition of a resource set can use. The environment
// has the resource document without an attribute pages. Set PERMIT_API_KEY.

use Permit\Model\AttributeType;
use Permit\Model\ResourceAttributeCreate;
use Permit\Model\ResourceAttributeUpdate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$attributes = (new Permit())->resourceAttributes();
$pages = $attributes->create(
    'document',
    new ResourceAttributeCreate('pages', AttributeType::Number),
);

try {
    echo "{$pages->key} is a {$pages->type}\n";

    $pages = $attributes->update(
        'document',
        'pages',
        new ResourceAttributeUpdate(description: 'How long the document is'),
    );
    echo "{$pages->key}: {$pages->description}\n";
} finally {
    // This also deletes the resource sets of documents whose conditions use the attribute.
    $attributes->delete('document', 'pages');
}

// Output:
// pages is a number
// pages: How long the document is
