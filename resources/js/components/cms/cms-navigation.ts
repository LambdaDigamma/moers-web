import { type NavItem } from '@/types';
import { type CmsContext, type OrganisationAbility } from '@/types/cms';
import { FileText, LayoutGrid, ListTree, Newspaper, Settings, Users } from 'lucide-react';

export interface CmsNavItem extends NavItem {
    /** The item is only shown to members whose role grants this ability. */
    ability: OrganisationAbility;
}

export interface CmsNavGroup {
    title: string;
    items: CmsNavItem[];
}

/**
 * The CMS sidebar sections of an organisation. Later sections (posts and feeds,
 * events and places, pages, city data) add their own group here, each item
 * gated by the ability it needs.
 */
function cmsNavigationGroups(slug: string): CmsNavGroup[] {
    return [
        {
            title: 'Organisation',
            items: [
                {
                    title: 'Übersicht',
                    url: route('cms.dashboard', { organisation: slug }, false),
                    icon: LayoutGrid,
                    ability: 'view-content',
                },
                {
                    title: 'Mitglieder',
                    url: route('cms.members.index', { organisation: slug }, false),
                    icon: Users,
                    ability: 'manage-members',
                },
                {
                    title: 'Einstellungen',
                    url: route('cms.settings.edit', { organisation: slug }, false),
                    icon: Settings,
                    ability: 'manage-settings',
                },
            ],
        },
        {
            title: 'Inhalte',
            items: [
                {
                    title: 'Beiträge',
                    url: route('cms.posts.index', { organisation: slug }, false),
                    icon: FileText,
                    ability: 'view-content',
                },
                {
                    title: 'News-Tab',
                    url: route('cms.news-tab.index', { organisation: slug }, false),
                    icon: Newspaper,
                    ability: 'view-content',
                },
                {
                    title: 'Feeds',
                    url: route('cms.feeds.index', { organisation: slug }, false),
                    icon: ListTree,
                    ability: 'view-content',
                },
            ],
        },
    ];
}

export function cmsNavigation(cms: CmsContext): CmsNavGroup[] {
    return cmsNavigationGroups(cms.organisation.slug)
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => cms.abilities.includes(item.ability)),
        }))
        .filter((group) => group.items.length > 0);
}
