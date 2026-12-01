import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { Node, NodeViewWrapper, ReactNodeViewRenderer, type ReactNodeViewProps } from '@tiptap/react';
import { GalleryHorizontal, Image as ImageIcon, ImagePlus, Link2, LoaderCircle, Quote, Trash2, Video, X, type LucideIcon } from 'lucide-react';
import { ChangeEvent, ReactNode, useId, useState } from 'react';

export type UploadedContentImage = {
    id: number;
    url: string;
};

export type UploadContentImage = (file: File) => Promise<UploadedContentImage>;

type GalleryImage = {
    mediaId: number;
    src: string | null;
};

type PostContentNodeOptions = {
    uploadImage: UploadContentImage | null;
};

/**
 * Node names shared with Modules\News\Content\PostContentNode; Modules\Festival\Content\ContentBlocks turns each node into a block of the apps.
 */
export const postContentNodeNames = {
    image: 'imageBlock',
    gallery: 'galleryBlock',
    quote: 'quoteBlock',
    link: 'linkBlock',
    video: 'videoBlock',
} as const;

function NodeFrame({
    icon: Icon,
    label,
    selected,
    onRemove,
    children,
}: {
    icon: LucideIcon;
    label: string;
    selected: boolean;
    onRemove: () => void;
    children: ReactNode;
}) {
    return (
        <NodeViewWrapper
            className={cn('bg-muted/30 my-4 rounded-lg border p-3', selected ? 'border-ring ring-ring/30 ring-2' : 'border-border')}
            contentEditable={false}
        >
            <div className="mb-3 flex items-center gap-2">
                <span
                    className="text-muted-foreground flex size-6 cursor-grab items-center justify-center"
                    data-drag-handle
                >
                    <Icon className="size-4" />
                </span>
                <span className="text-foreground text-xs font-medium">{label}</span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="text-muted-foreground hover:text-destructive ml-auto size-7"
                    onClick={onRemove}
                    aria-label={`${label} entfernen`}
                >
                    <Trash2 />
                </Button>
            </div>
            <div className="grid gap-2">{children}</div>
        </NodeViewWrapper>
    );
}

function QuoteView({ node, updateAttributes, deleteNode, selected }: ReactNodeViewProps) {
    const id = useId();

    return (
        <NodeFrame
            icon={Quote}
            label="Zitat"
            selected={selected}
            onRemove={deleteNode}
        >
            <label
                className="sr-only"
                htmlFor={`${id}-text`}
            >
                Zitat
            </label>
            <Textarea
                id={`${id}-text`}
                className="min-h-20 resize-y"
                placeholder="Was wurde gesagt?"
                value={node.attrs.text ?? ''}
                onChange={(event) => updateAttributes({ text: event.target.value })}
            />
            <label
                className="sr-only"
                htmlFor={`${id}-source`}
            >
                Quelle
            </label>
            <Input
                id={`${id}-source`}
                placeholder="Quelle, z. B. Name der Künstlerin"
                value={node.attrs.source ?? ''}
                onChange={(event) => updateAttributes({ source: event.target.value })}
            />
        </NodeFrame>
    );
}

function LinkView({ node, updateAttributes, deleteNode, selected }: ReactNodeViewProps) {
    const id = useId();

    return (
        <NodeFrame
            icon={Link2}
            label="Link"
            selected={selected}
            onRemove={deleteNode}
        >
            <label
                className="sr-only"
                htmlFor={`${id}-url`}
            >
                URL
            </label>
            <Input
                id={`${id}-url`}
                type="url"
                inputMode="url"
                placeholder="https://"
                value={node.attrs.url ?? ''}
                onChange={(event) => updateAttributes({ url: event.target.value })}
            />
            <label
                className="sr-only"
                htmlFor={`${id}-title`}
            >
                Titel
            </label>
            <Input
                id={`${id}-title`}
                placeholder="Titel (optional, sonst die Domain)"
                value={node.attrs.title ?? ''}
                onChange={(event) => updateAttributes({ title: event.target.value })}
            />
        </NodeFrame>
    );
}

/**
 * A video hosted elsewhere. Its size and length are read from the player once the browser has
 * loaded it, and can be typed in for a stream the browser cannot play.
 */
function VideoView({ node, updateAttributes, deleteNode, selected }: ReactNodeViewProps) {
    const id = useId();
    const url = typeof node.attrs.url === 'string' ? node.attrs.url.trim() : '';
    const numberOrNull = (value: string) => (value === '' || Number.isNaN(Number(value)) ? null : Number(value));

    return (
        <NodeFrame
            icon={Video}
            label="Video"
            selected={selected}
            onRemove={deleteNode}
        >
            {/^https?:\/\//.test(url) ? (
                <video
                    key={url}
                    src={url}
                    controls
                    playsInline
                    preload="metadata"
                    className="max-h-72 w-full rounded-md bg-black"
                    onLoadedMetadata={(event) => {
                        const video = event.currentTarget;

                        if (video.videoWidth > 0 && node.attrs.width === null) {
                            updateAttributes({
                                width: video.videoWidth,
                                height: video.videoHeight,
                                duration: Number.isFinite(video.duration) ? Math.round(video.duration * 10) / 10 : null,
                            });
                        }
                    }}
                />
            ) : null}
            <label
                className="sr-only"
                htmlFor={`${id}-url`}
            >
                Video-URL
            </label>
            <Input
                id={`${id}-url`}
                type="url"
                inputMode="url"
                placeholder="https://…/video.mp4 oder …/master.m3u8"
                value={node.attrs.url ?? ''}
                onChange={(event) => updateAttributes({ url: event.target.value, width: null, height: null, duration: null })}
            />
            <label
                className="sr-only"
                htmlFor={`${id}-caption`}
            >
                Bildunterschrift
            </label>
            <Input
                id={`${id}-caption`}
                placeholder="Bildunterschrift (optional)"
                value={node.attrs.caption ?? ''}
                onChange={(event) => updateAttributes({ caption: event.target.value })}
            />
            <div className="grid grid-cols-3 gap-2">
                {(
                    [
                        ['width', 'Breite (px)'],
                        ['height', 'Höhe (px)'],
                        ['duration', 'Dauer (s)'],
                    ] as const
                ).map(([attribute, label]) => (
                    <Input
                        key={attribute}
                        type="number"
                        min={0}
                        step={attribute === 'duration' ? '0.1' : '1'}
                        aria-label={label}
                        placeholder={label}
                        value={node.attrs[attribute] ?? ''}
                        onChange={(event) => updateAttributes({ [attribute]: numberOrNull(event.target.value) })}
                    />
                ))}
            </div>
        </NodeFrame>
    );
}

function ImageView({ node, updateAttributes, deleteNode, selected }: ReactNodeViewProps) {
    const id = useId();

    return (
        <NodeFrame
            icon={ImageIcon}
            label="Bild"
            selected={selected}
            onRemove={deleteNode}
        >
            {node.attrs.src ? (
                <img
                    src={node.attrs.src}
                    alt=""
                    className="max-h-80 w-full rounded-md object-contain"
                />
            ) : (
                <p className="text-muted-foreground text-sm">Bild #{node.attrs.mediaId}</p>
            )}
            <label
                className="sr-only"
                htmlFor={`${id}-caption`}
            >
                Bildunterschrift
            </label>
            <Input
                id={`${id}-caption`}
                placeholder="Bildunterschrift (optional)"
                value={node.attrs.caption ?? ''}
                onChange={(event) => updateAttributes({ caption: event.target.value })}
            />
        </NodeFrame>
    );
}

function GalleryView({ node, updateAttributes, deleteNode, selected, extension }: ReactNodeViewProps) {
    const uploadImage = (extension.options as PostContentNodeOptions).uploadImage;
    const images: GalleryImage[] = Array.isArray(node.attrs.images) ? node.attrs.images : [];
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const addImages = async (event: ChangeEvent<HTMLInputElement>) => {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';

        if (!uploadImage || files.length === 0) {
            return;
        }

        setUploading(true);
        setError(null);

        try {
            const uploaded = await uploadImages(uploadImage, files);
            updateAttributes({ images: [...images, ...uploaded] });
        } catch (uploadError) {
            setError(uploadError instanceof Error ? uploadError.message : 'Die Bilder konnten nicht hochgeladen werden.');
        } finally {
            setUploading(false);
        }
    };

    return (
        <NodeFrame
            icon={GalleryHorizontal}
            label={`Galerie · ${images.length} Bilder`}
            selected={selected}
            onRemove={deleteNode}
        >
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {images.map((image, index) => (
                    <div
                        key={`${image.mediaId}-${index}`}
                        className="group bg-muted relative aspect-square overflow-hidden rounded-md"
                    >
                        {image.src ? (
                            <img
                                src={image.src}
                                alt=""
                                className="size-full object-cover"
                            />
                        ) : null}
                        <Button
                            type="button"
                            variant="secondary"
                            size="icon"
                            className="absolute top-1 right-1 size-6 opacity-90"
                            onClick={() => updateAttributes({ images: images.filter((_, imageIndex) => imageIndex !== index) })}
                            aria-label={`Bild ${index + 1} entfernen`}
                        >
                            <X />
                        </Button>
                    </div>
                ))}
                {uploadImage ? (
                    <label className="border-input text-muted-foreground hover:bg-accent flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-md border border-dashed text-xs">
                        {uploading ? <LoaderCircle className="size-4 animate-spin" /> : <ImagePlus className="size-4" />}
                        Hinzufügen
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            multiple
                            className="sr-only"
                            disabled={uploading}
                            onChange={addImages}
                        />
                    </label>
                ) : null}
            </div>
            {images.length < 2 ? <p className="text-muted-foreground text-xs">Eine Galerie braucht mindestens zwei Bilder.</p> : null}
            {error ? <p className="text-destructive text-xs">{error}</p> : null}
        </NodeFrame>
    );
}

export async function uploadImages(uploadImage: UploadContentImage, files: File[]): Promise<GalleryImage[]> {
    const uploaded: GalleryImage[] = [];

    for (const file of files) {
        const image = await uploadImage(file);
        uploaded.push({ mediaId: image.id, src: image.url });
    }

    return uploaded;
}

/**
 * A block node whose attributes are edited in a React view. The attributes travel through the
 * clipboard as JSON in `data-attrs`, so copying a block keeps its content.
 */
function typedNode(name: string, defaults: Record<string, unknown>, view: (props: ReactNodeViewProps) => ReactNode) {
    return Node.create<PostContentNodeOptions>({
        name,
        group: 'block',
        atom: true,
        draggable: true,
        selectable: true,

        addOptions() {
            return { uploadImage: null };
        },

        addAttributes() {
            return Object.fromEntries(Object.entries(defaults).map(([key, value]) => [key, { default: value, rendered: false }]));
        },

        parseHTML() {
            return [
                {
                    tag: `div[data-type="${name}"]`,
                    getAttrs: (element) => {
                        try {
                            return JSON.parse(element.getAttribute('data-attrs') ?? '{}');
                        } catch {
                            return {};
                        }
                    },
                },
            ];
        },

        renderHTML({ node }) {
            return ['div', { 'data-type': name, 'data-attrs': JSON.stringify(node.attrs) }];
        },

        addNodeView() {
            return ReactNodeViewRenderer(view);
        },
    });
}

export function postContentNodes(uploadImage: UploadContentImage | null) {
    return [
        typedNode(postContentNodeNames.image, { mediaId: null, src: null, caption: null }, ImageView).configure({ uploadImage }),
        typedNode(postContentNodeNames.gallery, { images: [] }, GalleryView).configure({ uploadImage }),
        typedNode(postContentNodeNames.quote, { text: null, source: null }, QuoteView),
        typedNode(postContentNodeNames.link, { url: null, title: null }, LinkView),
        typedNode(postContentNodeNames.video, { url: null, caption: null, width: null, height: null, duration: null }, VideoView),
    ];
}
