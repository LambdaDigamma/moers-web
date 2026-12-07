import { type PageStatus, pageStatusLabels, StatusDot } from '@/components/content/page-status';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from '@/components/ui/empty';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { dayDifference, formatDate } from '@/lib/date-format';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Modal, visitModal } from '@inertiaui/modal-react';
import { Languages, MoreHorizontal, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface PageListItem {
    id: string;
    title: string;
    slug: string | null;
    version: number;
    updatedAt: string | null;
    sites: { handle: string; name: string; status: PageStatus }[];
    screens: string[];
    can: { delete: boolean };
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

/** "Heute, 14:05", "Gestern, 09:30" or the date, for when a page last changed. */
function changedAt(value: string | null): string {
    if (!value) {
        return '–';
    }

    const time = formatDate(value, { hour: '2-digit', minute: '2-digit' });
    const days = dayDifference(value);

    if (days === 0) {
        return `Heute, ${time}`;
    }

    if (days === -1) {
        return `Gestern, ${time}`;
    }

    return formatDate(value, { day: 'numeric', month: 'short', year: 'numeric' }) ?? '–';
}

function matches(item: PageListItem, search: string): boolean {
    const term = search.trim().toLocaleLowerCase('de');

    return term === '' || item.title.toLocaleLowerCase('de').includes(term) || (item.slug ?? '').toLocaleLowerCase('de').includes(term);
}

function PageActions({ item, organisation, onDelete }: { item: PageListItem; organisation: string; onDelete: () => void }) {
    const [origin, ...translations] = item.sites;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-8"
                    aria-label={`Aktionen für ${item.title}`}
                >
                    <MoreHorizontal className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild>
                    <Link href={route('organisations.pages.edit', { organisation, page: item.id })}>
                        <Pencil />
                        Bearbeiten{origin ? ` (${origin.name})` : ''}
                    </Link>
                </DropdownMenuItem>
                {translations.map((site) => (
                    <DropdownMenuItem
                        key={site.handle}
                        asChild
                    >
                        <Link href={route('organisations.pages.edit', { organisation, page: item.id, site: site.handle })}>
                            <Languages />
                            {site.name} bearbeiten
                        </Link>
                    </DropdownMenuItem>
                ))}
                {item.can.delete && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={onDelete}
                        >
                            <Trash2 />
                            Löschen
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export default function PagesIndex({ pages, screens, can }: PagesIndexProps) {
    const page = usePage<OrganisationAccessSharedData & { errors: Record<string, string> }>();
    const { organisationAccess: access, errors } = page.props;
    const organisation = access.organisation.slug;
    const [search, setSearch] = useState('');
    const [deleting, setDeleting] = useState<PageListItem | null>(null);
    const shown = pages.filter((item) => matches(item, search));

    const assign = (screen: FixedScreen, pageId: string) => {
        router.put(
            route('organisations.pages.screens.update', { organisation }),
            { screen: screen.handle, page: pageId === NONE ? null : pageId, version: screen.version },
            { preserveScroll: true },
        );
    };

    const destroy = (item: PageListItem) => {
        if (!item.can.delete || item.screens.length > 0) {
            return;
        }

        router.delete(route('organisations.pages.destroy', { organisation, page: item.id }), {
            data: { version: item.version },
            preserveScroll: true,
        });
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
                        <InputError message={errors.screen} />
                    </CardContent>
                </Card>
            )}

            {pages.length === 0 ? (
                <Empty className="border">
                    <EmptyHeader>
                        <EmptyTitle>Noch keine Seiten</EmptyTitle>
                        <EmptyDescription>Diese Organisation hat noch keine Seiten.</EmptyDescription>
                    </EmptyHeader>
                </Empty>
            ) : (
                <div className="grid gap-3">
                    <div className="relative max-w-sm">
                        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Seiten suchen"
                            aria-label="Seiten nach Titel oder Kürzel suchen"
                            className="pl-8"
                        />
                    </div>
                    <InputError message={errors.page ?? errors.stale_entry} />
                    <div className="bg-background overflow-x-auto rounded-lg border shadow-xs">
                        <Table className="min-w-[680px]">
                            <TableHeader className="bg-muted/40">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="h-9 px-3">Titel</TableHead>
                                    <TableHead className="h-9 w-[130px] px-3">Sprachen</TableHead>
                                    <TableHead className="h-9 w-[180px] px-3">Verwendet für</TableHead>
                                    <TableHead className="h-9 w-[150px] px-3">Geändert</TableHead>
                                    <TableHead className="h-9 w-[56px] px-3">
                                        <span className="sr-only">Aktionen</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {shown.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell
                                            colSpan={5}
                                            className="text-muted-foreground px-3 py-6 text-center text-sm"
                                        >
                                            Keine Seite passt zu „{search.trim()}“.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {shown.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="max-w-0 px-3 py-2">
                                            <Link
                                                href={route('organisations.pages.edit', { organisation, page: item.id })}
                                                className="block truncate font-medium hover:underline"
                                            >
                                                {item.title}
                                            </Link>
                                            {item.slug && (
                                                <span className="text-muted-foreground block truncate font-mono text-xs">/{item.slug}</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="px-3 py-2">
                                            <span className="flex flex-wrap gap-2.5">
                                                {item.sites.map((site) => (
                                                    <Tooltip key={site.handle}>
                                                        <TooltipTrigger asChild>
                                                            <Link
                                                                href={route('organisations.pages.edit', {
                                                                    organisation,
                                                                    page: item.id,
                                                                    site: site.handle,
                                                                })}
                                                                className="inline-flex items-center gap-1.5 text-xs uppercase"
                                                                aria-label={`${site.name}: ${pageStatusLabels[site.status]}`}
                                                            >
                                                                <StatusDot status={site.status} />
                                                                {site.handle}
                                                            </Link>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            {site.name}: {pageStatusLabels[site.status]}
                                                        </TooltipContent>
                                                    </Tooltip>
                                                ))}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground px-3 py-2 text-sm">
                                            {item.screens.length > 0 ? item.screens.join(', ') : '–'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground px-3 py-2 text-sm whitespace-nowrap">
                                            {item.updatedAt ? (
                                                <time
                                                    dateTime={item.updatedAt}
                                                    title={formatDate(item.updatedAt, { dateStyle: 'full', timeStyle: 'short' }) ?? undefined}
                                                >
                                                    {changedAt(item.updatedAt)}
                                                </time>
                                            ) : (
                                                '–'
                                            )}
                                        </TableCell>
                                        <TableCell className="px-3 py-2 text-right">
                                            <PageActions
                                                item={item}
                                                organisation={organisation}
                                                onDelete={() => {
                                                    setDeleting(item);
                                                    void visitModal('#delete-page');
                                                }}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </div>
            )}

            <Modal
                name="delete-page"
                role="alertdialog"
                closeButton={false}
                title={`Seite „${deleting?.title ?? ''}“ löschen?`}
                description={
                    'Die Seite und alle ihre Sprachen und Fassungen werden gelöscht. Das lässt sich nicht rückgängig machen.' +
                    (deleting && deleting.screens.length > 0
                        ? ` Sie wird noch verwendet für: ${deleting.screens.join(', ')}. Wähle dort zuerst eine andere Seite.`
                        : '')
                }
                onAfterLeave={() => setDeleting(null)}
                footer={({ close }) => (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={close}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deleting === null || !deleting.can.delete || deleting.screens.length > 0}
                            onClick={() => {
                                if (deleting && deleting.can.delete && deleting.screens.length === 0) {
                                    destroy(deleting);
                                    void close();
                                }
                            }}
                        >
                            Löschen
                        </Button>
                    </>
                )}
            />
        </OrganisationTabPage>
    );
}
