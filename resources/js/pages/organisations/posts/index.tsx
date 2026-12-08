import { DefaultPagination } from '@/components/default-pagination';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { dateTimeFormat } from '@/lib/date';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, Link, usePage } from '@inertiajs/react';
import { FilePlus2, Newspaper, Pencil } from 'lucide-react';

type PostListItem = {
    id: number;
    title: string | null;
    summary: string | null;
    published_at: string | null;
    archived_at: string | null;
    external_href: string | null;
    source_name: string | null;
    header_image_url: string | null;
    can_edit: boolean;
};

function formatDateTime(value: string | null) {
    if (!value) {
        return 'Nicht veröffentlicht';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return dateTimeFormat({ dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function PostStatus({ post }: { post: PostListItem }) {
    return (
        <div className="flex flex-wrap gap-1.5">
            <Badge variant={post.published_at ? 'default' : 'outline'}>{post.published_at ? 'Veröffentlicht' : 'Entwurf'}</Badge>
            {post.archived_at ? <Badge variant="secondary">Archiviert</Badge> : null}
            {post.external_href ? <Badge variant="outline">Extern</Badge> : null}
        </div>
    );
}

export default function PostsIndex({ posts, canCreate }: { posts: Paginator<PostListItem>; canCreate: boolean }) {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;
    const organisation = access.organisation.slug;

    return (
        <OrganisationTabPage>
            <Head title={`Beiträge · ${access.organisation.name}`} />
            <div className="flex flex-col gap-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Beiträge"
                        description="Die Beiträge dieser Organisation. Feeds ordnen sie, der News-Tab zeigt sie in den Apps."
                    />
                    {canCreate && (
                        <Button asChild>
                            <Link href={route('organisations.posts.create', { organisation })}>
                                <FilePlus2 data-icon="inline-start" />
                                Beitrag erstellen
                            </Link>
                        </Button>
                    )}
                </div>

                {posts.data.length === 0 ? (
                    <Empty className="border">
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <Newspaper />
                            </EmptyMedia>
                            <EmptyTitle>Noch keine Beiträge</EmptyTitle>
                            <EmptyDescription>Diese Organisation hat noch keine Beiträge.</EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                ) : (
                    <div className="bg-background overflow-hidden rounded-lg border shadow-xs">
                        <Table className="min-w-[760px]">
                            <TableHeader className="bg-muted/40">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="h-9 w-[72px] px-3">Bild</TableHead>
                                    <TableHead className="h-9 px-3">Beitrag</TableHead>
                                    <TableHead className="h-9 w-[180px] px-3">Status</TableHead>
                                    <TableHead className="h-9 w-[160px] px-3">Quelle</TableHead>
                                    <TableHead className="h-9 w-[180px] px-3">Veröffentlicht</TableHead>
                                    <TableHead className="h-9 w-[120px] px-3 text-right">Aktion</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {posts.data.map((post) => (
                                    <TableRow key={post.id}>
                                        <TableCell className="px-3 py-2">
                                            <div className="bg-muted flex size-12 items-center justify-center overflow-hidden rounded-md">
                                                {post.header_image_url ? (
                                                    <img
                                                        src={post.header_image_url}
                                                        alt={post.title ?? 'Post'}
                                                        className="h-full w-full object-cover"
                                                    />
                                                ) : (
                                                    <Newspaper className="text-muted-foreground size-4" />
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="max-w-[360px] px-3 py-2">
                                            <div className="flex min-w-0 flex-col gap-1">
                                                <div className="text-foreground truncate font-medium">{post.title ?? 'Ohne Titel'}</div>
                                                <div className="text-muted-foreground line-clamp-1 text-sm">
                                                    {post.summary ?? 'Keine Zusammenfassung hinterlegt.'}
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="px-3 py-2">
                                            <PostStatus post={post} />
                                        </TableCell>
                                        <TableCell className="text-muted-foreground px-3 py-2 text-sm">{post.source_name ?? 'Direkt'}</TableCell>
                                        <TableCell className="text-muted-foreground px-3 py-2 text-sm">{formatDateTime(post.published_at)}</TableCell>
                                        <TableCell className="px-3 py-2 text-right">
                                            {post.can_edit && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link href={route('organisations.posts.edit', { organisation, post: post.id })}>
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

                <DefaultPagination paginator={posts} />
            </div>
        </OrganisationTabPage>
    );
}
