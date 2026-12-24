<?php

declare(strict_types=1);

// Creates a type of object to protect, with the actions that users can do on it. The environment
// has no resource invoice yet. Set PERMIT_API_KEY.

use Permit\Model\ActionBlockEditable;
use Permit\Model\ResourceCreate;
use Permit\Model\ResourceUpdate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$resources = (new Permit())->resources();
$invoice = $resources->create(new ResourceCreate('invoice', 'Invoice', [
    'read' => new ActionBlockEditable(),
    'pay' => new ActionBlockEditable(name: 'Pay the invoice'),
]));

try {
    echo "Created the resource {$invoice->key}\n";
    echo 'Can it be paid? ', isset($invoice->actions['pay']) ? 'yes' : 'no', "\n";

    // This keeps the actions. New actions would replace all old ones.
    $invoice = $resources->update('invoice', new ResourceUpdate(description: 'What customers owe'));
    echo "Its description is: {$invoice->description}\n";
} finally {
    // This also deletes all that belongs to the resource, such as its roles and instances.
    $resources->delete('invoice');
}

// Output:
// Created the resource invoice
// Can it be paid? yes
// Its description is: What customers owe
