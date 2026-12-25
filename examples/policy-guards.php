<?php

declare(strict_types=1);

// Guards the project shop, and locks a permission in all of its environments. They have the role
// viewer and the resource document. Policy guards are early access. Set PERMIT_API_KEY to a key of
// the organization, which has no guard scope yet.

use Permit\Model\PolicyGuardRuleCreate;
use Permit\Model\PolicyGuardScopeCreate;
use Permit\Model\PolicyGuardScopeDetailCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$guards = $permit->policyGuards();

$shop = new PolicyGuardScopeDetailCreate('shop');
$guards->createScope(new PolicyGuardScopeCreate('company', [$shop]));

// The API creates the rule in a task. This waits for it, but a task that fails does not throw.
$viewersRead = new PolicyGuardRuleCreate('document', 'read', isAllowed: true, roleKey: 'viewer');
$task = $guards->createRule('company', $viewersRead, wait: 10.0);
echo "The task: {$task->status}\n";

foreach ($guards->allRules('company') as $rule) {
    echo "{$rule->roleKey} may {$rule->actionKey} a {$rule->resourceKey}\n";
}

// Without the scope, nothing is locked. The permission that the rule gave stays in the project.
$guards->deleteScope('company');

// Output:
// The task: success
// viewer may read a document
