<?php

declare(strict_types=1);

// Lets the users of one set read the documents of another. The environment has the user set
// employees and the resource set public_documents, and no rule for them. condition-sets.php shows
// how to create such sets. Set PERMIT_API_KEY.

use Permit\Filter\ConditionSetRuleFilter;
use Permit\Model\ConditionSetRuleCreate;
use Permit\Model\ConditionSetRuleRemove;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$rules = $permit->conditionSetRules();

$rules->create(new ConditionSetRuleCreate('employees', 'document:read', 'public_documents'));

foreach ($rules->all(new ConditionSetRuleFilter(userSet: 'employees')) as $rule) {
    echo "{$rule->permission} on {$rule->resourceSet}\n";
}

// A rule has no key of its own in a call. Its sets and its permission name it.
$rules->delete(new ConditionSetRuleRemove('employees', 'document:read', 'public_documents'));

// Output:
// document:read on public_documents
