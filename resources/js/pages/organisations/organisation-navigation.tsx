import { Navbar, NavbarItem, NavbarSection } from '@/components/ui/navbar';
import { type OrganisationAbility, type OrganisationAccess } from '@/types/organisation-access';

interface OrganisationTab {
    title: string;
    route: string;
    /** Route names that mark this tab as current. */
    current: string;
    /** Shown only to viewers whose role grants this ability; without one, the tab is public. */
    ability?: OrganisationAbility;
}

const tabs: OrganisationTab[] = [
    { title: 'Überblick', route: 'organisations.show', current: 'organisations.show' },
    { title: 'Veranstaltungen', route: 'organisations.events.index', current: 'organisations.events.*' },
    { title: 'Beiträge', route: 'organisations.posts.index', current: 'organisations.posts.*' },
    { title: 'News-Tab', route: 'organisations.news-tab.index', current: 'organisations.news-tab.*', ability: 'view-content' },
    { title: 'Feeds', route: 'organisations.feeds.index', current: 'organisations.feeds.*', ability: 'view-content' },
    { title: 'Mitglieder', route: 'organisations.members.index', current: 'organisations.members.*', ability: 'manage-members' },
    { title: 'Einstellungen', route: 'organisations.settings.edit', current: 'organisations.settings.*', ability: 'manage-settings' },
];

/**
 * The tabs of an organisation's page: the public ones for everyone, the others for members
 * whose role allows them.
 */
export function OrganisationNavigation({ access }: { access: OrganisationAccess }) {
    const visibleTabs = tabs.filter((tab) => tab.ability === undefined || access.abilities.includes(tab.ability));

    return (
        <Navbar>
            <NavbarSection>
                {visibleTabs.map((tab) => (
                    <NavbarItem
                        key={tab.route}
                        href={route(tab.route, { organisation: access.organisation.slug })}
                        current={route().current(tab.current)}
                    >
                        {tab.title}
                    </NavbarItem>
                ))}
            </NavbarSection>
        </Navbar>
    );
}
