import { LinkDialog, type TextLink } from '@/components/link-dialog';
import { postContentNodeNames, postContentNodes, type UploadContentImage, uploadImages } from '@/components/post-content-nodes';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { EditorContent, type JSONContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    GalleryHorizontal,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link,
    Link2,
    List,
    ListOrdered,
    LoaderCircle,
    type LucideIcon,
    Pilcrow,
    Quote,
    Redo2,
    Undo2,
    Video,
} from 'lucide-react';
import { ChangeEvent, useRef, useState } from 'react';

type RichTextEditorProps = {
    value: JSONContent;
    onChange: (value: JSONContent) => void;
    invalid?: boolean;
    /**
     * Stores a picture for the image and gallery blocks. Without it those blocks cannot be inserted.
     */
    onUploadImage?: UploadContentImage;
    /**
     * Offers only what page text blocks keep: paragraphs, headings of level 2 and 3, lists, bold,
     * italic and links. Without it, the editor offers the blocks of a post.
     */
    restricted?: boolean;
    disabled?: boolean;
};

const acceptedImageTypes = 'image/jpeg,image/png,image/webp,image/gif';

const restrictedExtensions = [
    StarterKit.configure({
        heading: { levels: [2, 3] },
        blockquote: false,
        codeBlock: false,
        code: false,
        horizontalRule: false,
        strike: false,
        underline: false,
        link: { openOnClick: false, autolink: false, protocols: ['mailto', 'tel'] },
    }),
];

export function RichTextEditor({ value, onChange, invalid = false, onUploadImage, restricted = false, disabled = false }: RichTextEditorProps) {
    const uploadImageRef = useRef(onUploadImage);
    uploadImageRef.current = onUploadImage;
    const imageInputRef = useRef<HTMLInputElement>(null);
    const galleryInputRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [linkDialog, setLinkDialog] = useState<{ current: TextLink | null } | null>(null);
    const canUploadImages = Boolean(onUploadImage);

    const editor = useEditor({
        editable: !disabled,
        extensions: restricted
            ? restrictedExtensions
            : [
                  StarterKit,
                  ...postContentNodes(
                      onUploadImage
                          ? (file) => {
                                if (!uploadImageRef.current) {
                                    return Promise.reject(new Error('Bilder können erst nach dem ersten Speichern eingefügt werden.'));
                                }

                                return uploadImageRef.current(file);
                            }
                          : null,
                  ),
              ],
        content: value,
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'min-h-72 px-4 py-3 text-sm leading-6 text-foreground outline-none',
            },
        },
        onUpdate: ({ editor: activeEditor }) => {
            onChange(activeEditor.getJSON());
        },
    });

    const run = (command: () => boolean) => {
        command();
        editor?.commands.focus();
    };

    const insertImages = async (event: ChangeEvent<HTMLInputElement>, asGallery: boolean) => {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';

        if (!editor || !uploadImageRef.current || files.length === 0) {
            return;
        }

        setUploading(true);
        setUploadError(null);

        try {
            const images = await uploadImages(uploadImageRef.current, files);
            const content =
                asGallery && images.length > 1
                    ? [{ type: postContentNodeNames.gallery, attrs: { images } }]
                    : images.map((image) => ({ type: postContentNodeNames.image, attrs: { mediaId: image.mediaId, src: image.src } }));

            editor.chain().focus().insertContent(content).run();
        } catch (error) {
            setUploadError(error instanceof Error ? error.message : 'Das Bild konnte nicht hochgeladen werden.');
        } finally {
            setUploading(false);
        }
    };

    const insertBlock = (type: string) => run(() => editor?.chain().focus().insertContent({ type }).run() ?? false);

    const openLinkDialog = () => {
        if (!editor) {
            return;
        }

        const attributes = editor.getAttributes('link') as { href?: string; target?: string | null };

        setLinkDialog({
            current:
                editor.isActive('link') && attributes.href
                    ? { href: attributes.href, target: attributes.target === '_blank' ? '_blank' : null }
                    : null,
        });
    };

    /** Links the selection, or inserts the address as linked text when nothing is selected. */
    const applyLink = (link: TextLink) => {
        if (!editor) {
            return;
        }

        if (editor.state.selection.empty && !editor.isActive('link')) {
            const text = link.href.replace(/^(mailto:|tel:|https?:\/\/)/, '').replace(/\/$/, '');
            run(() =>
                editor
                    .chain()
                    .focus()
                    .insertContent({ type: 'text', text, marks: [{ type: 'link', attrs: link }] })
                    .run(),
            );

            return;
        }

        run(() => editor.chain().focus().extendMarkRange('link').setLink(link).run());
    };

    const uploadHint = canUploadImages ? undefined : 'Bilder können nach dem ersten Speichern eingefügt werden';

    const toolbarButtonClass = (isActive = false) =>
        cn(
            'text-muted-foreground size-8 border border-transparent',
            'hover:text-accent-foreground',
            isActive && 'border-input bg-accent text-accent-foreground shadow-xs',
        );

    const toolbarButton = ({
        label,
        icon: Icon,
        isActive,
        onClick,
        disabled = false,
        pressed,
    }: {
        label: string;
        icon: LucideIcon;
        isActive?: boolean;
        onClick: () => void;
        disabled?: boolean;
        pressed?: boolean;
    }) => (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className={toolbarButtonClass(isActive)}
                    onClick={onClick}
                    disabled={disabled}
                    aria-label={label}
                    aria-pressed={pressed}
                >
                    <Icon />
                    <span className="sr-only">{label}</span>
                </Button>
            </TooltipTrigger>
            <TooltipContent side="bottom">{label}</TooltipContent>
        </Tooltip>
    );

    return (
        <div
            className={cn('bg-background overflow-hidden rounded-lg border shadow-xs', invalid ? 'border-destructive' : 'border-input')}
            aria-invalid={invalid}
        >
            <div className="border-border bg-muted/40 flex flex-wrap items-center gap-1 border-b p-1.5">
                {toolbarButton({
                    label: 'Absatz',
                    icon: Pilcrow,
                    isActive: editor?.isActive('paragraph'),
                    pressed: editor?.isActive('paragraph') ?? false,
                    onClick: () => run(() => editor?.chain().focus().setParagraph().run() ?? false),
                    disabled: !editor || disabled,
                })}
                {toolbarButton({
                    label: 'Überschrift 2',
                    icon: Heading2,
                    isActive: editor?.isActive('heading', { level: 2 }),
                    pressed: editor?.isActive('heading', { level: 2 }) ?? false,
                    onClick: () => run(() => editor?.chain().focus().toggleHeading({ level: 2 }).run() ?? false),
                    disabled: !editor || disabled,
                })}
                {restricted &&
                    toolbarButton({
                        label: 'Überschrift 3',
                        icon: Heading3,
                        isActive: editor?.isActive('heading', { level: 3 }),
                        pressed: editor?.isActive('heading', { level: 3 }) ?? false,
                        onClick: () => run(() => editor?.chain().focus().toggleHeading({ level: 3 }).run() ?? false),
                        disabled: !editor || disabled,
                    })}
                <div
                    className="bg-border mx-1 h-6 w-px"
                    aria-hidden="true"
                />
                {toolbarButton({
                    label: 'Fett',
                    icon: Bold,
                    isActive: editor?.isActive('bold'),
                    pressed: editor?.isActive('bold') ?? false,
                    onClick: () => run(() => editor?.chain().focus().toggleBold().run() ?? false),
                    disabled: !editor || disabled,
                })}
                {toolbarButton({
                    label: 'Kursiv',
                    icon: Italic,
                    isActive: editor?.isActive('italic'),
                    pressed: editor?.isActive('italic') ?? false,
                    onClick: () => run(() => editor?.chain().focus().toggleItalic().run() ?? false),
                    disabled: !editor || disabled,
                })}
                {restricted &&
                    toolbarButton({
                        label: editor?.isActive('link') ? 'Link bearbeiten' : 'Link setzen',
                        icon: Link,
                        isActive: editor?.isActive('link'),
                        pressed: editor?.isActive('link') ?? false,
                        onClick: openLinkDialog,
                        disabled: !editor || disabled,
                    })}
                <div
                    className="bg-border mx-1 h-6 w-px"
                    aria-hidden="true"
                />
                {toolbarButton({
                    label: 'Aufzählung',
                    icon: List,
                    isActive: editor?.isActive('bulletList'),
                    pressed: editor?.isActive('bulletList') ?? false,
                    onClick: () => run(() => editor?.chain().focus().toggleBulletList().run() ?? false),
                    disabled: !editor || disabled,
                })}
                {toolbarButton({
                    label: 'Nummerierte Liste',
                    icon: ListOrdered,
                    isActive: editor?.isActive('orderedList'),
                    pressed: editor?.isActive('orderedList') ?? false,
                    onClick: () => run(() => editor?.chain().focus().toggleOrderedList().run() ?? false),
                    disabled: !editor || disabled,
                })}
                {!restricted && (
                    <>
                        <div
                            className="bg-border mx-1 h-6 w-px"
                            aria-hidden="true"
                        />
                        {toolbarButton({
                            label: uploadHint ?? 'Bild einfügen',
                            icon: uploading ? LoaderCircle : ImagePlus,
                            onClick: () => imageInputRef.current?.click(),
                            disabled: !editor || !canUploadImages || uploading,
                        })}
                        {toolbarButton({
                            label: uploadHint ?? 'Galerie einfügen',
                            icon: GalleryHorizontal,
                            onClick: () => galleryInputRef.current?.click(),
                            disabled: !editor || !canUploadImages || uploading,
                        })}
                        {toolbarButton({
                            label: 'Zitat einfügen',
                            icon: Quote,
                            onClick: () => insertBlock(postContentNodeNames.quote),
                            disabled: !editor || disabled,
                        })}
                        {toolbarButton({
                            label: 'Link einfügen',
                            icon: Link2,
                            onClick: () => insertBlock(postContentNodeNames.link),
                            disabled: !editor || disabled,
                        })}
                        {toolbarButton({
                            label: 'Video einfügen',
                            icon: Video,
                            onClick: () => insertBlock(postContentNodeNames.video),
                            disabled: !editor || disabled,
                        })}
                        <input
                            ref={imageInputRef}
                            type="file"
                            accept={acceptedImageTypes}
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden="true"
                            onChange={(event) => insertImages(event, false)}
                        />
                        <input
                            ref={galleryInputRef}
                            type="file"
                            accept={acceptedImageTypes}
                            multiple
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden="true"
                            onChange={(event) => insertImages(event, true)}
                        />
                    </>
                )}
                <div className="ml-auto flex gap-1">
                    {toolbarButton({
                        label: 'Rückgängig',
                        icon: Undo2,
                        onClick: () => run(() => editor?.chain().focus().undo().run() ?? false),
                        disabled: !editor || !editor.can().undo(),
                    })}
                    {toolbarButton({
                        label: 'Wiederholen',
                        icon: Redo2,
                        onClick: () => run(() => editor?.chain().focus().redo().run() ?? false),
                        disabled: !editor || !editor.can().redo(),
                    })}
                </div>
            </div>
            {uploadError ? (
                <p
                    className="border-border text-destructive border-b px-4 py-2 text-xs"
                    role="alert"
                >
                    {uploadError}
                </p>
            ) : null}
            <EditorContent
                editor={editor}
                className="max-w-none [&_.ProseMirror_h2]:mt-6 [&_.ProseMirror_h2]:text-xl [&_.ProseMirror_h2]:font-semibold [&_.ProseMirror_li]:ml-5 [&_.ProseMirror_ol]:list-decimal [&_.ProseMirror_p]:my-3 [&_.ProseMirror_strong]:font-semibold [&_.ProseMirror_ul]:list-disc"
            />
            {restricted && (
                <LinkDialog
                    open={linkDialog !== null}
                    onOpenChange={(open) => !open && setLinkDialog(null)}
                    current={linkDialog?.current ?? null}
                    onApply={applyLink}
                    onRemove={() => editor && run(() => editor.chain().focus().extendMarkRange('link').unsetLink().run())}
                />
            )}
        </div>
    );
}
