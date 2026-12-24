<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The groups of an environment. The members of a group are users, and they get the roles that the
 * group has on objects. A group can join another group, and its members then get the roles of that
 * group too, see {@see GroupsService::joinGroup()}.
 *
 * A group is an object of a resource type, which is `group` unless {@see GroupsService::create()}
 * names another. The methods take a group as `support` for the type `group`, as `team:support` for
 * another type, or by its ID. The `$groupInstanceKey` of a returned group is the key without the
 * type. The lists of the users, roles, children and parents of a group take the key and not the ID.
 *
 * A group belongs to one tenant, and its users and roles are always assigned in that tenant.
 *
 * In those four lists, name a group with the key `direct` as `group:direct`. The API reads `direct`
 * alone as another operation.
 *
 * The API reads a key in the form of a UUID as an ID. If the key of a group has that form, put
 * `group:` in front of it too. Otherwise the API does not find the group, and the list of its users
 * is empty. Only a {@see \Permit\Model\GroupAssignment} always takes the key alone.
 */
final readonly class GroupsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
