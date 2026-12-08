import { type ContentBlock, ContentBlocks, type ContentImage } from '@/components/content-blocks';
import { DefaultContainer } from '@/components/default-container';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dateTimeFormat } from '@/lib/date';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, ChevronLeft, Pencil } from 'lucide-react';
import { ReactNode } from 'react';

type PostProps = {
    post: {
        id: number;
        title: string;
        summary: string | null;
        published_at: string | null;
        external_href: string | null;
        /** The summary, when the post has a body of its own; otherwise the body is the summary. */
        lead: string | null;
        source_name: string | null;
        header_image: ContentImage | null;
        blocks: ContentBlock[];
        /** Set when the viewer may edit the post. */
        edit_url: string | null;
    };
};

const formatDate = (value: string | null) => {
    if (!value) {
        return null;
    }

    return dateTimeFormat({
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
};

function NewsShow({ post }: PostProps) {
    return (
        <>
            <SeoHead
                title={post.title}
                description={post.summary ?? `Aktuelle Meldung aus Moers: ${post.title}.`}
                type="article"
            />

            <PageHeader
                badge="Nachrichten"
                title={post.title}
                description={[formatDate(post.published_at), post.source_name].filter(Boolean).join(' · ') || 'Aktuell'}
                actions={
                    <>
                        {post.edit_url && (
                            <Button asChild>
                                <Link href={post.edit_url}>
                                    <Pencil data-icon="inline-start" />
                                    Bearbeiten
                                </Link>
                            </Button>
                        )}
                        <Button
                            asChild
                            variant="outline"
                        >
                            <Link href={route('news.index')}>
                                <ChevronLeft data-icon="inline-start" />
                                Alle Nachrichten
                            </Link>
                        </Button>
                    </>
                }
            />
            <DefaultContainer className="py-12 md:py-16">
                <article className="flex max-w-3xl flex-col items-start gap-10">
                    {post.header_image && (
                        <figure className="flex w-full flex-col gap-2">
                            <img
                                src={post.header_image.url}
                                alt={post.header_image.alt ?? ''}
                                width={post.header_image.width ?? undefined}
                                height={post.header_image.height ?? undefined}
                                className="bg-muted aspect-[16/9] w-full rounded-xl object-cover"
                            />
                            {post.header_image.credits && (
                                <figcaption className="text-muted-foreground text-sm">Foto: {post.header_image.credits}</figcaption>
                            )}
                        </figure>
                    )}
                    {post.lead && <p className="text-foreground text-xl leading-8 font-medium">{post.lead}</p>}
                    {post.blocks.length > 0 ? (
                        <ContentBlocks blocks={post.blocks} />
                    ) : (
                        <p className="text-muted-foreground text-lg leading-8">Zu diesem Beitrag liegt noch kein ausführlicher Text vor.</p>
                    )}
                    {post.external_href && (
                        <Button
                            asChild
                            variant="outline"
                        >
                            <a
                                href={post.external_href}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Extern weiterlesen
                                <ArrowUpRight data-icon="inline-end" />
                            </a>
                        </Button>
                    )}
                </article>
            </DefaultContainer>
        </>
    );
}

NewsShow.layout = (page: ReactNode) => <AppLayout children={page} />;

export default NewsShow;
