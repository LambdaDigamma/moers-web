import { type SharedData } from '@/types';

export type OrganisationAbility =
    | 'view-content'
    | 'create-content'
    | 'edit-own-content'
    | 'edit-all-content'
    | 'publish-content'
    | 'delete-content'
    | 'manage-members'
    | 'manage-settings';

export type OrganisationRoleValue = 'owner' | 'editor' | 'author' | 'viewer';

export interface OrganisationRoleOption {
    value: OrganisationRoleValue;
    label: string;
    description: string;
}

export interface MemberOrganisation {
    id: number;
    name: string;
    slug: string;
    logoPath: string | null;
    role: OrganisationRoleValue;
    roleLabel: string;
}

/**
 * Shared on every /organisations/{organisation} page: the organisation and the viewer's role and
 * abilities there (none for guests). For showing or hiding tabs and actions only; the server's
 * policies decide what is allowed.
 */
export interface OrganisationAccess {
    organisation: {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        logoPath: string | null;
    };
    role: OrganisationRoleOption | null;
    abilities: OrganisationAbility[];
    isPlatformAdmin: boolean;
}

export interface OrganisationAccessSharedData extends SharedData {
    organisationAccess: OrganisationAccess;
}
