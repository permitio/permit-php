<?php

declare(strict_types=1);

// Copies the policy of an environment into a new one, and deletes the copy again. Set
// PERMIT_API_KEY to an API key of the project shop or of the organization. The project has the
// environment staging, and none with the key example-copy.

use Permit\Model\EnvironmentCopy;
use Permit\Model\EnvironmentCopyTarget;
use Permit\Model\EnvironmentCreate;
use Permit\Model\TaskStatus;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$environments = (new Permit())->environments();
$target = new EnvironmentCopyTarget(
    newEnvironment: new EnvironmentCreate('example-copy', 'A copy of staging'),
);

$task = $environments->startCopy('shop', 'staging', new EnvironmentCopy($target));
while ($task->status === TaskStatus::Processing->value) {
    // The API answers when the copy ends, or after 20 seconds.
    $task = $environments->getCopyResult('shop', 'staging', $task->taskId, wait: 20);
}
if ($task->status !== TaskStatus::Success->value) {
    throw new RuntimeException("The copy ended as {$task->status}: {$task->error?->message}");
}

try {
    $copy = $environments->get('shop', 'example-copy');
    echo "{$copy->key} is ready: {$copy->name}\n";
} finally {
    $environments->delete('shop', 'example-copy');
}

// Output:
// example-copy is ready: A copy of staging
