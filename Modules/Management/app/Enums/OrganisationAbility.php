<?php

namespace Modules\Management\Enums;

/**
 * What a member may do inside an organisation. Which role grants which
 * ability is defined once, in OrganisationRole::abilities().
 */
enum OrganisationAbility: string
{
    case ViewContent = 'view-content';
    case CreateContent = 'create-content';
    case EditOwnContent = 'edit-own-content';
    case EditAllContent = 'edit-all-content';
    case PublishContent = 'publish-content';
    case DeleteContent = 'delete-content';
    case ManageMembers = 'manage-members';
    case ManageSettings = 'manage-settings';
}
