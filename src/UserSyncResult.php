<?php

declare(strict_types=1);

namespace Permit;

use Permit\Model\UserRead;

/** What {@see Service\UsersService::sync()} did. */
final readonly class UserSyncResult
{
    /** @internal */
    public function __construct(
        /** The user after the change. */
        public UserRead $user,
        /**
         * Whether the API created the user, and did not update one. The client sends the request
         * again after a lost reply, a server error or a conflict. If an earlier request created the
         * user, this is false although the call created it. So do not rely on it for a step that
         * must not be missed, such as a welcome message.
         */
        public bool $created,
    ) {}
}
