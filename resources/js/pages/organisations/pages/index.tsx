import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';

type PageStatus = 'published' | 'changed' | 'draft';

interface PageListItem {
    id: string;
    title: string;
    slug: string | null;
    updatedAt: string | null;
    sites: { handle: string; name: string; status: PageStatus }[];
    screens: string[];
}

interface FixedScreen {
    handle: string;
    label: string;
    pageId: string | null;
    version: number;
}

interface PagesIndexProps {
    pages: PageListItem[];
    screens: FixedScreen[];
    can: { create: boolean; assignScreens: boolean };
}

const NONE = '__none__';

export const statusLabels: Record<PageStatus, string> = {
    published: 'veröffentlicht',
    changed: 'unveröffentlichte Änderungen',
    draft: 'Entwurf',
};

export function StatusBadge({ status, prefix }: { status: PageStatus; prefix?: string }) {
    return (
        <Badge variant={status === 'published' ? 'default' : status === 'changed' ? 'outline' : 'secondary'}>
            {prefix && <span className="uppercase">{prefix}</span>}
            {statusLabels[status]}
        </Badge>
    );
}

export default function PagesIndex({ pages, screens, can }: PagesIndexProps) {
    const page = usePage<OrganisationAccessSharedData & { errors: Record<string, string> }>();
    const { organisationAccess: access, errors } = page.props;
    const organisation = access.organisation.slug;

    const assign = (screen: FixedScreen, pageId: string) => {
        router.put(
            route('organisations.pages.screens.update', { organisation }),
            { screen: screen.handle, page: pageId === NONE ? null : pageId, version: screen.version },
            { preserveScroll: true },
        );
    };

    return (
        <OrganisationTabPage>
            <Head title={`Seiten · ${access.organisation.name}`} />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    title="Seiten"
                    description="Seiten aus Blöcken, die die Apps zeigen. Änderungen an veröffentlichten Seiten erscheinen erst, wenn du sie veröffentlichst."
                />
                {can.create && (
                    <Button asChild>
                        <Link href={route('organisations.pages.create', { organisation })}>
                            <Plus className="size-4" />
                            Neue Seite
                        </Link>
                    </Button>
                )}
            </div>

            {screens.length > 0 && (
                <Card className="max-w-3xl">
                    <CardHeader>
                        <CardTitle>Bildschirme der Apps</CardTitle>
                        <CardDescription>Welche Seite die Apps an festen Stellen zeigen. Der Wechsel braucht kein App-Update.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {screens.map((screen) => (
                            <div
                                key={screen.handle}
                                className="grid gap-2 sm:grid-cols-[12rem_1fr] sm:items-center"
                            >
                                <Label htmlFor={`screen-${screen.handle}`}>{screen.label}</Label>
                                <Select
                                    value={screen.pageId ?? NONE}
                                    onValueChange={(value) => assign(screen, value)}
                                    disabled={!can.assignScreens}
                                >
                                    <SelectTrigger
                                        id={`screen-${screen.handle}`}
                                        className="max-w-sm"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>Keine Seite</SelectItem>
                                        {pages.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.title}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        ))}
                        <InputError message={errors.page ?? errors.screen ?? errors.stale_entry} />
                    </CardContent>
                </Card>
            )}

            <div className="flex max-w-3xl flex-col gap-3">
                {pages.length === 0 && (
                    <Card>
                        <CardContent className="text-muted-foreground py-6 text-sm">Diese Organisation hat noch keine Seiten.</CardContent>
                    </Card>
                )}

                {pages.map((item) => (
                    <Card key={item.id}>
                        <CardHeader className="flex flex-row items-start justify-between gap-4">
                            <div className="grid min-w-0 gap-2">
                                <CardTitle className="truncate">{item.title}</CardTitle>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {item.sites.map((site) => (
                                        <StatusBadge
                                            key={site.handle}
                                            status={site.status}
                                            prefix={site.handle}
                                        />
                                    ))}
                                </div>
                                {item.screens.length > 0 && <CardDescription>Verwendet für: {item.screens.join(', ')}</CardDescription>}
                                {item.slug && <p className="text-muted-foreground font-mono text-xs">/{item.slug}</p>}
                            </div>
                            <Button
                                variant="outline"
                                size="sm"
                                asChild
                            >
                                <Link href={route('organisations.pages.edit', { organisation, page: item.id })}>
                                    <Pencil className="size-4" />
                                    Bearbeiten
                                </Link>
                            </Button>
                        </CardHeader>
                    </Card>
                ))}
            </div>
        </OrganisationTabPage>
    );
}
