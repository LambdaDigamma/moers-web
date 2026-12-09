import { DefaultContainer } from '@/components/default-container';
import { DefaultPagination } from '@/components/default-pagination';
import { NewsPreview } from '@/components/news-preview';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import AppLayout from '@/layouts/app-layout';
import { type HomeNewsPost } from '@/types/home';
import { Newspaper } from 'lucide-react';
import { ReactNode } from 'react';

function NewsIndex({ posts }: { posts: Paginator<HomeNewsPost> }) {
    const [leadPost, ...remainingPosts] = posts.data;
    const topPosts = remainingPosts.slice(0, 3);
    const morePosts = remainingPosts.slice(3);
    return (
        <>
            <SeoHead
                title="Aktuelle News aus Moers"
                description="Aktuelle Nachrichten und Meldungen aus Moers, gesammelt aus regionalen Quellen und übersichtlich mit Vorschau dargestellt."
            />
            <PageHeader
                badge="Nachrichten"
                title="Aktuelles aus Moers"
                description="Nachrichten aus der Stadt und der Region. Alle Meldungen mit Quelle, Datum und einem direkten Link zum Beitrag."
            />
            <DefaultContainer className="flex flex-col gap-10 py-8 md:py-10">
                {!leadPost ? (
                    <Empty>
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <Newspaper />
                            </EmptyMedia>
                            <EmptyTitle>Keine Nachrichten verfügbar</EmptyTitle>
                            <EmptyDescription>Aktuell sind keine Beiträge veröffentlicht.</EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                ) : (
                    <>
                        <section
                            aria-label="Aktuelle Nachrichten"
                            className="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)] lg:gap-10"
                        >
                            <NewsPreview
                                post={leadPost}
                                variant="lead"
                            />
                            <ul className="divide-border flex flex-col divide-y">
                                {topPosts.map((post) => (
                                    <li
                                        key={post.id}
                                        className="py-5 first:pt-0 last:pb-0"
                                    >
                                        <NewsPreview
                                            post={post}
                                            variant="row"
                                        />
                                    </li>
                                ))}
                            </ul>
                        </section>
                        {morePosts.length > 0 && (
                            <section
                                aria-label="Weitere Nachrichten"
                                className="border-border grid gap-x-8 gap-y-10 border-t pt-10 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                {morePosts.map((post) => (
                                    <NewsPreview
                                        key={post.id}
                                        post={post}
                                    />
                                ))}
                            </section>
                        )}
                        <DefaultPagination paginator={posts} />
                    </>
                )}
            </DefaultContainer>
        </>
    );
}

NewsIndex.layout = (page: ReactNode) => <AppLayout children={page} />;
export default NewsIndex;
