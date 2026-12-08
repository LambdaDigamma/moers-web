import { cn } from '@/lib/utils';
import { ArrowUpRight } from 'lucide-react';
import { Fragment, type ReactNode } from 'react';

export type ContentImage = {
    url: string;
    width: number | null;
    height: number | null;
    alt: string | null;
    credits: string | null;
};

type RichTextMark = { type: string; attrs?: { href?: string } };

type RichTextNode = {
    type: string;
    text?: string;
    attrs?: { level?: number; start?: number };
    content?: RichTextNode[];
    marks?: RichTextMark[];
};

/** A block of a body, as Modules\Festival\Content\ContentBlocks builds it for the apps. */
export type ContentBlock =
    | { type: 'text'; text: RichTextNode }
    | { type: 'image'; image: ContentImage; caption: string | null }
    | { type: 'gallery'; images: ContentImage[] }
    | { type: 'video'; video: { url: string; poster_url: string | null; width: number | null; height: number | null }; caption: string | null }
    | { type: 'quote'; text: string; source: string | null }
    | { type: 'link'; title: string; url: string };

function withMarks(text: string, marks: RichTextMark[] = []): ReactNode {
    return marks.reduce<ReactNode>((node, mark) => {
        switch (mark.type) {
            case 'bold':
                return <strong className="text-foreground font-semibold">{node}</strong>;
            case 'italic':
                return <em>{node}</em>;
            case 'link':
                return mark.attrs?.href ? (
                    <a
                        href={mark.attrs.href}
                        className="text-foreground underline decoration-current/30 underline-offset-4 hover:decoration-current"
                        rel="noreferrer"
                        target={mark.attrs.href.startsWith('http') ? '_blank' : undefined}
                    >
                        {node}
                    </a>
                ) : (
                    node
                );
            default:
                return node;
        }
    }, text);
}

function RichText({ nodes = [] }: { nodes?: RichTextNode[] }) {
    return nodes.map((node, index) => {
        const children = <RichText nodes={node.content} />;

        switch (node.type) {
            case 'text':
                return <Fragment key={index}>{withMarks(node.text ?? '', node.marks)}</Fragment>;
            case 'hardBreak':
                return <br key={index} />;
            case 'paragraph':
                return node.content?.length ? <p key={index}>{children}</p> : null;
            case 'heading':
                return (node.attrs?.level ?? 2) <= 2 ? (
                    <h2
                        key={index}
                        className="font-display tracking-title text-foreground pt-4 text-2xl font-semibold"
                    >
                        {children}
                    </h2>
                ) : (
                    <h3
                        key={index}
                        className="font-display text-foreground pt-2 text-xl font-semibold"
                    >
                        {children}
                    </h3>
                );
            case 'bulletList':
                return (
                    <ul
                        key={index}
                        className="list-disc space-y-2 pl-6"
                    >
                        {children}
                    </ul>
                );
            case 'orderedList':
                return (
                    <ol
                        key={index}
                        start={node.attrs?.start}
                        className="list-decimal space-y-2 pl-6"
                    >
                        {children}
                    </ol>
                );
            case 'listItem':
                return (
                    <li
                        key={index}
                        className="[&>p]:inline"
                    >
                        {children}
                    </li>
                );
            case 'horizontalRule':
                return (
                    <hr
                        key={index}
                        className="border-border"
                    />
                );
            default:
                return <Fragment key={index}>{children}</Fragment>;
        }
    });
}

function Figure({ image, caption, className }: { image: ContentImage; caption?: string | null; className?: string }) {
    const note = [caption, image.credits && `Foto: ${image.credits}`].filter(Boolean).join(' · ');

    return (
        <figure className={cn('flex flex-col gap-2', className)}>
            <img
                src={image.url}
                alt={image.alt ?? caption ?? ''}
                width={image.width ?? undefined}
                height={image.height ?? undefined}
                loading="lazy"
                className="bg-muted h-auto w-full rounded-xl object-cover"
            />
            {note && <figcaption className="text-muted-foreground text-sm">{note}</figcaption>}
        </figure>
    );
}

/** The body of a post or page: text, pictures, videos, quotes and links. */
export function ContentBlocks({ blocks }: { blocks: ContentBlock[] }) {
    return (
        <div className="text-foreground/90 flex flex-col gap-6 text-lg leading-8">
            {blocks.map((block, index) => {
                switch (block.type) {
                    case 'text':
                        return (
                            <div
                                key={index}
                                className="flex flex-col gap-5"
                            >
                                <RichText nodes={block.text.content} />
                            </div>
                        );
                    case 'image':
                        return (
                            <Figure
                                key={index}
                                image={block.image}
                                caption={block.caption}
                                className="my-2"
                            />
                        );
                    case 'gallery':
                        return (
                            <div
                                key={index}
                                className="my-2 grid grid-cols-2 gap-3"
                            >
                                {block.images.map((image) => (
                                    <Figure
                                        key={image.url}
                                        image={image}
                                    />
                                ))}
                            </div>
                        );
                    case 'video':
                        return (
                            <figure
                                key={index}
                                className="my-2 flex flex-col gap-2"
                            >
                                <video
                                    src={block.video.url}
                                    poster={block.video.poster_url ?? undefined}
                                    width={block.video.width ?? undefined}
                                    height={block.video.height ?? undefined}
                                    controls
                                    preload="metadata"
                                    className="h-auto w-full rounded-xl bg-black"
                                />
                                {block.caption && <figcaption className="text-muted-foreground text-sm">{block.caption}</figcaption>}
                            </figure>
                        );
                    case 'quote':
                        return (
                            <blockquote
                                key={index}
                                className="border-accent-500 my-2 border-l-4 pl-6"
                            >
                                <p className="font-display text-foreground text-2xl leading-snug">„{block.text}“</p>
                                {block.source && <footer className="text-muted-foreground mt-3 text-base">{block.source}</footer>}
                            </blockquote>
                        );
                    case 'link':
                        return (
                            <a
                                key={index}
                                href={block.url}
                                target="_blank"
                                rel="noreferrer"
                                className="border-border bg-card hover:bg-muted flex items-center justify-between gap-4 rounded-xl border px-5 py-4 text-base font-semibold transition-colors"
                            >
                                <span className="min-w-0 truncate">{block.title}</span>
                                <ArrowUpRight className="size-5 shrink-0" />
                            </a>
                        );
                    default:
                        return null;
                }
            })}
        </div>
    );
}
