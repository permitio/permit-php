<?php

declare(strict_types=1);

// Invites a person to a tenant, and makes them a user when they accept. The environment has the
// tenant engineering and the role viewer, and no user carol yet. Set PERMIT_API_KEY.

use Permit\Model\UserInviteApprove;
use Permit\Model\UserInviteCreate;
use Permit\Model\UserInviteStatus;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
// An invite takes the IDs of the role and the tenant, and not their keys. Permit sends no email.
$invite = $permit->userInvites()->create(new UserInviteCreate(
    'carol@example.com',
    roleId: $permit->roles()->get('viewer')->id,
    tenantId: $permit->tenants()->get('engineering')->id,
    status: UserInviteStatus::Pending,
    key: 'carol',
));

try {
    echo "Invited {$invite->email}\n";
    $approval = new UserInviteApprove($invite->email, 'carol');
    $carol = $permit->userInvites()->approve($invite->id, $approval);
    echo "{$carol->key} is a user now\n";
    $permit->users()->delete('carol');
} finally {
    $permit->userInvites()->delete($invite->id);
}

// Output:
// Invited carol@example.com
// carol is a user now
