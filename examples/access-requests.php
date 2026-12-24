<?php

declare(strict_types=1);

// Asks for a role as the user alice, and approves it as the user dana. Both are in the tenant
// engineering, where alice is no editor yet. The Elements configuration document-access is an
// approval flow in which the role of dana has level 1, and the role editor has level 3. Access
// requests are early access. Set PERMIT_API_KEY.

use Permit\Exception\ForbiddenException;
use Permit\Model\AccessRequestCreateDetails;
use Permit\Model\AccessRequestReview;
use Permit\Model\AccessRequestUserCreate;
use Permit\Model\UserRoleRemove;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$requests = $permit->accessRequests();
$config = 'document-access';
$tenant = 'engineering';

$asked = $requests->create($config, 'alice', $tenant, new AccessRequestUserCreate(
    new AccessRequestCreateDetails($tenant, 'editor'),
    reason: 'I write the next report',
));
echo "The request of alice is {$asked->status}\n";

try {
    $review = new AccessRequestReview('Welcome');
    $reviewed = $requests->approve($config, 'dana', $tenant, $asked->id, $review);
} catch (ForbiddenException) {
    exit("dana is no reviewer, or somebody was faster\n");
}
echo "Now it is {$reviewed->status}\n";

// Take away the role that the approval gave. The request itself stays.
$permit->users()->unassignRole('alice', new UserRoleRemove('editor', $tenant));

// Output:
// The request of alice is pending
// Now it is approved
