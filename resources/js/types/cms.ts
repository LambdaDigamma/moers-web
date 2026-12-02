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

export interface CmsOrganisationSummary {
    id: number;
    name: string;
    slug: string;
    role: OrganisationRoleValue | null;
    roleLabel: string | null;
}

/**
 * Shared on every /cms/{organisation} page. For showing or hiding UI only;
 * the server's policies decide what is allowed.
 */
export interface CmsContext {
    organisation: {
        id: number;
        name: string;
        slug: string;
        logoPath: string | null;
    };
    role: OrganisationRoleOption | null;
    abilities: OrganisationAbility[];
    isPlatformAdmin: boolean;
    organisations: CmsOrganisationSummary[];
}

export interface CmsSharedData extends SharedData {
    cms: CmsContext;
}
