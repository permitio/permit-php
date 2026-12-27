<?php

declare(strict_types=1);

// Creates a set of users and a set of documents, for a rule as in condition-set-rules.php. The
// environment has the resource document with the attribute confidential. Set PERMIT_API_KEY.

use Permit\Model\ConditionSetCreate;
use Permit\Model\ConditionSetType;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$sets = $permit->conditionSets();

$staff = $sets->create(new ConditionSetCreate(
    'staff',
    'Staff',
    conditions: ['allOf' => [['allOf' => [['user.email' => ['contains' => '@example.com']]]]]],
    type: ConditionSetType::Userset,
));
echo "{$staff->key} is a {$staff->type}\n";

$open = $sets->create(new ConditionSetCreate(
    'open_documents',
    'Open documents',
    conditions: ['allOf' => [['allOf' => [['resource.confidential' => ['equals' => false]]]]]],
    resourceId: 'document',
    type: ConditionSetType::Resourceset,
));
echo "{$open->key} is a {$open->type}\n";

// This also deletes the rules of the sets.
$sets->delete($staff->key);
$sets->delete($open->key);

// Output:
// staff is a userset
// open_documents is a resourceset
