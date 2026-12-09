import { formatPublishedAt } from '@/lib/date-format';
import { cn } from '@/lib/utils';
import { type HomeNewsPost } from '@/types/home';
import { Link } from '@inertiajs/react';
import { ImageIcon, Pencil } from 'lucide-react';

type NewsPreviewProps = {
    post: HomeNewsPost;
    variant?: 'lead' | 'row' | 'tile';
    headingLevel?: 2 | 3;
};

export function NewsPreview({ post, variant = 'tile', headingLevel = 2 }: NewsPreviewProps) {
    const Heading = headingLevel === 2 ? 'h2' : 'h3';
    const isRow = variant === 'row';
    const showsMedia = Boolean(post.header_image_url) || variant === 'tile';
    const className = cn(
        'group focus-visible:outline-ring flex min-w-0 gap-4 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4',
        isRow ? 'flex-row' : 'flex-col',
    );
    const content = (
        <>
            {showsMedia && (
                <div
                    className={cn(
                        'bg-muted relative shrink-0 overflow-hidden rounded-lg',
                        isRow ? 'h-20 w-24 sm:w-[120px]' : 'aspect-video',
                        variant === 'lead' && 'rounded-xl lg:aspect-auto lg:h-[340px]',
                    )}
                >
                    {post.header_image_url ? (
                        <img
                            src={post.header_image_url}
                            alt=""
                            loading="lazy"
                            className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                        />
                    ) : (
                        <div className="text-muted-foreground flex size-full items-center justify-center">
                            <ImageIcon
                                className="size-7"
                                strokeWidth={1.5}
                            />
                        </div>
                    )}
                </div>
            )}
            <div className="flex min-w-0 flex-col gap-2">
                <div className="text-muted-foreground flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] leading-4">
                    {post.source_name && <span className="text-foreground font-semibold">{post.source_name}</span>}
                    {post.source_name && post.published_at && <span aria-hidden="true">·</span>}
                    {post.published_at && <time dateTime={post.published_at}>{formatPublishedAt(post.published_at)}</time>}
                </div>
                <Heading
                    className={cn(
                        'font-display tracking-heading leading-snug font-semibold group-hover:underline',
                        isRow ? 'line-clamp-3 text-base' : 'text-xl',
                        variant === 'lead' && 'text-2xl md:text-3xl md:leading-9',
                    )}
                >
                    {post.title}
                </Heading>
                {!isRow && post.summary && <p className="text-muted-foreground line-clamp-3 leading-7">{post.summary}</p>}
            </div>
        </>
    );

    const preview = post.external_href ? (
        <a
            href={post.external_href}
            target="_blank"
            rel="noreferrer"
            className={className}
        >
            {content}
        </a>
    ) : (
        <Link
            href={route('news.show', [post.id])}
            className={className}
        >
            {content}
        </Link>
    );

    if (!post.edit_url) {
        return preview;
    }

    return (
        <div className="flex min-w-0 flex-col gap-3">
            {preview}
            <Link
                href={post.edit_url}
                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 self-start text-sm font-medium"
            >
                <Pencil className="size-3.5" />
                Bearbeiten
            </Link>
        </div>
    );
}
