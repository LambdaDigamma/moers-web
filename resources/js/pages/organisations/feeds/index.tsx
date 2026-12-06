import { DefaultPagination } from '@/components/default-pagination';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, Link, usePage } from '@inertiajs/react';
import { FilePlus2, ListTree, Pencil } from 'lucide-react';

type FeedListItem = {
    id: number;
    name: string | null;
    identifier: string | null;
    posts_count: number;
    deleted_at: string | null;
};

function formatPostCount(count: number) {
    return new Intl.NumberFormat('de-DE').format(count);
}

export default function FeedsIndex({ feeds, canArrange }: { feeds: Paginator<FeedListItem>; canArrange: boolean }) {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;
    const organisation = access.organisation.slug;

    return (
        <OrganisationTabPage>
            <Head title={`Feeds · ${access.organisation.name}`} />
            <div className="flex flex-col gap-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Feeds"
                        description="Listen von Beiträgen in einer Reihenfolge. Die Bereiche des News-Tabs zeigen die Beiträge ihrer Feeds."
                    />
                    {canArrange && (
                        <Button asChild>
                            <Link href={route('organisations.feeds.create', { organisation })}>
                                <FilePlus2 data-icon="inline-start" />
                                Feed erstellen
                            </Link>
                        </Button>
                    )}
                </div>

                {feeds.data.length === 0 ? (
                    <Empty className="border">
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <ListTree />
                            </EmptyMedia>
                            <EmptyTitle>Noch keine Feeds</EmptyTitle>
                            <EmptyDescription>Diese Organisation hat noch keine Feeds.</EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                ) : (
                    <div className="bg-background overflow-hidden rounded-lg border shadow-xs">
                        <Table className="min-w-[640px]">
                            <TableHeader className="bg-muted/40">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="h-9 px-3">Feed</TableHead>
                                    <TableHead className="h-9 px-3">Kennung</TableHead>
                                    <TableHead className="h-9 w-[120px] px-3">Status</TableHead>
                                    <TableHead className="h-9 w-[120px] px-3 text-right">Beiträge</TableHead>
                                    <TableHead className="h-9 w-[120px] px-3 text-right">Aktion</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {feeds.data.map((feed) => (
                                    <TableRow key={feed.id}>
                                        <TableCell className="max-w-[280px] px-3 py-2">
                                            <div className="text-foreground truncate font-medium">{feed.name ?? 'Ohne Name'}</div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground max-w-[320px] px-3 py-2 text-sm">
                                            <div className="truncate">{feed.identifier ?? 'Keine Kennung'}</div>
                                        </TableCell>
                                        <TableCell className="px-3 py-2">
                                            {feed.deleted_at ? <Badge variant="secondary">Gelöscht</Badge> : <Badge>Aktiv</Badge>}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground px-3 py-2 text-right text-sm">
                                            {formatPostCount(feed.posts_count)}
                                        </TableCell>
                                        <TableCell className="px-3 py-2 text-right">
                                            {canArrange && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link href={route('organisations.feeds.edit', { organisation, feed: feed.id })}>
                                                        <Pencil data-icon="inline-start" />
                                                        Bearbeiten
                                                    </Link>
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <DefaultPagination paginator={feeds} />
            </div>
        </OrganisationTabPage>
    );
}
