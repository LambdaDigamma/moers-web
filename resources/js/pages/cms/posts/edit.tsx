import type { UploadedContentImage } from '@/components/post-content-nodes';
import { RichTextEditor } from '@/components/rich-text-editor';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from '@/components/ui/empty';
import { ErrorMessage, Field, FieldGroup, Fieldset, Legend } from '@/components/ui/fieldset';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import CmsLayout from '@/layouts/cms-layout';
import { type CmsSharedData } from '@/types/cms';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { JSONContent } from '@tiptap/react';
import { Archive, ImagePlus, LoaderCircle, Radio, RotateCcw, Save, Send, Trash2, Undo2, Video } from 'lucide-react';
import { ChangeEvent, FormEvent, useMemo, useState } from 'react';

type AvailableFeed = {
    id: number;
    name: string;
    identifier: string | null;
};

type EditablePost = {
    id: number;
    title: string | null;
    summary: string | null;
    slug: string | null;
    external_href: string | null;
    page_id: number | null;
    published_at: string | null;
    archived_at: string | null;
    deleted_at: string | null;
    is_imported: boolean;
    selected_feed_ids: number[];
    media_collections: {
        header?: App.Data.MediaData[];
    };
    video: {
        source: 'file' | 'url';
        file_name: string | null;
        url: string;
        poster_url: string | null;
        has_poster: boolean;
        width: number | null;
        height: number | null;
        duration: number | null;
    } | null;
};

type PostFormData = {
    _method?: 'put';
    title: string;
    summary: string;
    slug: string;
    external_href: string;
    feed_ids: number[];
    content: JSONContent;
    header_image: File | null;
    remove_header_image: boolean;
    video: File | null;
    video_url: string;
    video_width: string;
    video_height: string;
    video_duration: string;
    remove_video: boolean;
    video_poster: File | null;
    remove_video_poster: boolean;
};

type EditPostProps = {
    post: EditablePost | null;
    availableFeeds: AvailableFeed[];
    initialContent: JSONContent;
    can: { publish: boolean; archive: boolean };
};

function statusBadges(post: EditablePost | null) {
    if (!post) {
        return [<Badge key="new">Neu</Badge>];
    }

    return [
        post.published_at ? (
            <Badge key="published">Veröffentlicht</Badge>
        ) : (
            <Badge
                key="draft"
                variant="outline"
            >
                Entwurf
            </Badge>
        ),
        post.archived_at ? (
            <Badge
                key="archived"
                variant="secondary"
            >
                Archiviert
            </Badge>
        ) : null,
        post.external_href ? (
            <Badge
                key="external"
                variant="outline"
            >
                Extern
            </Badge>
        ) : null,
        post.is_imported ? (
            <Badge
                key="imported"
                variant="secondary"
            >
                Importiert
            </Badge>
        ) : null,
    ].filter(Boolean);
}

const fieldError = (errors: Partial<Record<keyof PostFormData | string, string>>, field: string) =>
    errors[field as keyof PostFormData] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

type VideoMetadata = { width: number; height: number; duration: number };

/**
 * Reads the pixel size and length of a video in the browser. The server stores what the
 * form submits, as it has no tool to read them. Resolves with null when the browser cannot
 * play the source, which is the case for HLS streams outside Safari.
 */
function measureVideo(source: string): Promise<VideoMetadata | null> {
    return new Promise((resolve) => {
        const video = document.createElement('video');

        video.preload = 'metadata';
        video.onloadedmetadata = () =>
            resolve(
                video.videoWidth > 0 && video.videoHeight > 0
                    ? {
                          width: video.videoWidth,
                          height: video.videoHeight,
                          duration: Number.isFinite(video.duration) ? Math.round(video.duration * 10) / 10 : 0,
                      }
                    : null,
            );
        video.onerror = () => resolve(null);
        video.src = source;
    });
}

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

async function uploadContentImage(organisation: string, postId: number, file: File): Promise<UploadedContentImage> {
    const body = new FormData();
    body.append('image', file);

    const response = await fetch(route('cms.posts.content-images.store', { organisation, post: postId }), {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
    });

    if (!response.ok) {
        const payload = await response.json().catch(() => null);

        throw new Error(payload?.errors?.image?.[0] ?? payload?.message ?? `${file.name} konnte nicht hochgeladen werden.`);
    }

    return response.json();
}

export default function EditPost({ post, availableFeeds, initialContent, can }: EditPostProps) {
    const { cms } = usePage<CmsSharedData>().props;
    const organisation = cms.organisation.slug;
    const [headerPreviewUrl, setHeaderPreviewUrl] = useState<string | null>(
        post?.media_collections.header?.[0]?.preview_url ?? post?.media_collections.header?.[0]?.full_url ?? null,
    );
    const [headerFileName, setHeaderFileName] = useState<string | null>(post?.media_collections.header?.[0]?.file_name ?? null);
    const form = useForm<PostFormData>({
        title: post?.title ?? '',
        summary: post?.summary ?? '',
        slug: post?.slug ?? '',
        external_href: post?.external_href ?? '',
        feed_ids: post?.selected_feed_ids ?? [],
        content: initialContent,
        header_image: null,
        remove_header_image: false,
        video: null,
        video_url: post?.video?.source === 'url' ? post.video.url : '',
        video_width: post?.video?.width?.toString() ?? '',
        video_height: post?.video?.height?.toString() ?? '',
        video_duration: post?.video?.duration?.toString() ?? '',
        remove_video: false,
        video_poster: null,
        remove_video_poster: false,
    });
    const [videoPreviewUrl, setVideoPreviewUrl] = useState<string | null>(post?.video?.url ?? null);
    const [videoFileName, setVideoFileName] = useState<string | null>(post?.video?.file_name ?? null);
    const [posterPreviewUrl, setPosterPreviewUrl] = useState<string | null>(post?.video?.poster_url ?? null);
    const [hasPoster, setHasPoster] = useState<boolean>(post?.video?.has_poster ?? false);

    const selectedFeedIds = useMemo(() => new Set(form.data.feed_ids), [form.data.feed_ids]);
    const contentError = fieldError(form.errors, 'content');
    const headerError = fieldError(form.errors, 'header_image');
    const videoError =
        fieldError(form.errors, 'video') ??
        form.errors.video_url ??
        form.errors.video_width ??
        form.errors.video_height ??
        form.errors.video_duration ??
        form.errors.video_poster;

    const clearUploads = () =>
        form.setData((data) => ({
            ...data,
            video: null,
            video_poster: null,
            remove_video: false,
            remove_video_poster: false,
        }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!post) {
            form.post(route('cms.posts.store', { organisation }), { forceFormData: true, onSuccess: clearUploads });
            return;
        }

        form.transform((data) => ({ ...data, _method: 'put' }));
        form.post(route('cms.posts.update', { organisation, post: post.id }), {
            forceFormData: true,
            onSuccess: clearUploads,
            onFinish: () => form.transform((data) => data),
        });
    };

    const updateFeedSelection = (feedId: number, checked: boolean) => {
        form.setData('feed_ids', checked ? [...form.data.feed_ids, feedId] : form.data.feed_ids.filter((id) => id !== feedId));
    };

    const handleHeaderSelection = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        if (!file) {
            return;
        }

        if (headerPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(headerPreviewUrl);
        }

        setHeaderPreviewUrl(URL.createObjectURL(file));
        setHeaderFileName(file.name);
        form.setData((data) => ({
            ...data,
            header_image: file,
            remove_header_image: false,
        }));
        event.target.value = '';
    };

    const removeHeader = () => {
        if (headerPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(headerPreviewUrl);
        }

        setHeaderPreviewUrl(null);
        setHeaderFileName(null);
        form.setData((data) => ({
            ...data,
            header_image: null,
            remove_header_image: true,
        }));
    };

    const applyVideoMetadata = (metadata: VideoMetadata | null) => {
        if (!metadata) {
            return;
        }

        form.setData((data) => ({
            ...data,
            video_width: metadata.width.toString(),
            video_height: metadata.height.toString(),
            video_duration: metadata.duration.toString(),
        }));
    };

    const handleVideoSelection = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        if (!file) {
            return;
        }

        if (videoPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(videoPreviewUrl);
        }

        const previewUrl = URL.createObjectURL(file);

        setVideoPreviewUrl(previewUrl);
        setVideoFileName(file.name);
        form.setData((data) => ({
            ...data,
            video: file,
            video_url: '',
            video_width: '',
            video_height: '',
            video_duration: '',
            remove_video: false,
        }));
        void measureVideo(previewUrl).then(applyVideoMetadata);
        event.target.value = '';
    };

    const handleVideoUrl = (url: string) => {
        if (videoPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(videoPreviewUrl);
        }

        const hasUrl = url.trim() !== '';

        setVideoPreviewUrl(hasUrl ? url : null);
        setVideoFileName(null);
        form.setData((data) => ({
            ...data,
            video: null,
            video_url: url,
            video_width: '',
            video_height: '',
            video_duration: '',
            remove_video: !hasUrl,
        }));
    };

    const removeVideo = () => {
        if (videoPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(videoPreviewUrl);
        }

        setVideoPreviewUrl(null);
        setVideoFileName(null);
        form.setData((data) => ({
            ...data,
            video: null,
            video_url: '',
            video_width: '',
            video_height: '',
            video_duration: '',
            remove_video: true,
        }));
    };

    const handlePosterSelection = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        if (!file) {
            return;
        }

        if (posterPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(posterPreviewUrl);
        }

        setPosterPreviewUrl(URL.createObjectURL(file));
        setHasPoster(true);
        form.setData((data) => ({
            ...data,
            video_poster: file,
            remove_video_poster: false,
        }));
        event.target.value = '';
    };

    const removePoster = () => {
        if (posterPreviewUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(posterPreviewUrl);
        }

        setPosterPreviewUrl(null);
        setHasPoster(false);
        form.setData((data) => ({
            ...data,
            video_poster: null,
            remove_video_poster: true,
        }));
    };

    const publish = () => {
        if (post) {
            router.post(route('cms.posts.publish', { organisation, post: post.id }));
        }
    };

    const unpublish = () => {
        if (post) {
            router.post(route('cms.posts.unpublish', { organisation, post: post.id }));
        }
    };

    const archive = () => {
        if (post) {
            router.post(route('cms.posts.archive', { organisation, post: post.id }));
        }
    };

    const unarchive = () => {
        if (post) {
            router.post(route('cms.posts.unarchive', { organisation, post: post.id }));
        }
    };

    return (
        <CmsLayout
            breadcrumbs={[
                { title: 'Beiträge', href: route('cms.posts.index', { organisation }) },
                {
                    title: post ? (post.title ?? 'Beitrag bearbeiten') : 'Beitrag erstellen',
                    href: post ? route('cms.posts.edit', { organisation, post: post.id }) : route('cms.posts.create', { organisation }),
                },
            ]}
        >
            <Head title={`${post ? 'Beitrag bearbeiten' : 'Beitrag erstellen'} · ${cms.organisation.name}`} />
            <div className="flex flex-col gap-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex min-w-0 flex-col gap-2">
                        <div className="flex flex-col gap-2">
                            <h1 className="text-foreground text-2xl font-semibold tracking-tight md:text-3xl">
                                {post ? (post.title ?? 'Beitrag bearbeiten') : 'Beitrag erstellen'}
                            </h1>
                            <div className="flex flex-wrap gap-2">{statusBadges(post)}</div>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            form="post-editor-form"
                            disabled={form.processing}
                        >
                            {form.processing ? (
                                <LoaderCircle
                                    data-icon="inline-start"
                                    className="animate-spin"
                                />
                            ) : (
                                <Save data-icon="inline-start" />
                            )}
                            Speichern
                        </Button>
                    </div>
                </div>

                <form
                    id="post-editor-form"
                    className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]"
                    onSubmit={submit}
                >
                    <div className="flex min-w-0 flex-col gap-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Beitrag</CardTitle>
                                <CardDescription>Titel und Zusammenfassung für Listen, APIs und öffentliche News-Ansichten.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <FieldGroup>
                                    <div className="grid gap-5">
                                        <Field data-invalid={Boolean(form.errors.title) || undefined}>
                                            <Label htmlFor="post-title">Titel</Label>
                                            <Input
                                                id="post-title"
                                                name="title"
                                                value={form.data.title}
                                                onChange={(event) => form.setData('title', event.target.value)}
                                                invalid={Boolean(form.errors.title)}
                                                aria-invalid={Boolean(form.errors.title)}
                                            />
                                            {form.errors.title ? <ErrorMessage>{form.errors.title}</ErrorMessage> : null}
                                        </Field>

                                        <Field data-invalid={Boolean(form.errors.summary) || undefined}>
                                            <Label htmlFor="post-summary">Zusammenfassung</Label>
                                            <Textarea
                                                id="post-summary"
                                                name="summary"
                                                className="min-h-28 resize-y"
                                                value={form.data.summary}
                                                onChange={(event) => form.setData('summary', event.target.value)}
                                                aria-invalid={Boolean(form.errors.summary)}
                                            />
                                            {form.errors.summary ? <ErrorMessage>{form.errors.summary}</ErrorMessage> : null}
                                        </Field>
                                    </div>
                                </FieldGroup>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Inhalt</CardTitle>
                                <CardDescription>
                                    Text mit Bildern, Galerien, Zitaten und Links. Die Apps zeigen jeden Block in seiner eigenen Darstellung.
                                    {post ? null : ' Bilder kannst Du nach dem ersten Speichern einfügen.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <RichTextEditor
                                    value={form.data.content}
                                    onChange={(content) => form.setData('content', content)}
                                    invalid={Boolean(contentError)}
                                    onUploadImage={post ? (file) => uploadContentImage(organisation, post.id, file) : undefined}
                                />
                                {contentError ? <p className="mt-3 text-base/6 text-red-600 sm:text-sm/6 dark:text-red-500">{contentError}</p> : null}
                            </CardContent>
                        </Card>
                    </div>

                    <aside className="flex flex-col gap-4 lg:sticky lg:top-6 lg:self-start">
                        {post?.is_imported ? (
                            <Alert>
                                <Radio className="size-4" />
                                <AlertTitle>RSS-Import</AlertTitle>
                                <AlertDescription>Importierte Felder können beim nächsten Import überschrieben werden.</AlertDescription>
                            </Alert>
                        ) : null}

                        <Card>
                            <CardHeader>
                                <CardTitle>Status</CardTitle>
                                <CardDescription>Veröffentlichen und Archivieren speichern keine offenen Formularänderungen.</CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {post ? (
                                    <>
                                        <div className="flex flex-wrap gap-2">{statusBadges(post)}</div>
                                        <Separator />
                                        {!can.publish && !can.archive ? (
                                            <p className="text-muted-foreground text-sm">
                                                Redakteur:innen dieser Organisation veröffentlichen den Beitrag.
                                            </p>
                                        ) : null}
                                        <div className="grid gap-2">
                                            {!can.publish ? null : post.published_at ? (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={unpublish}
                                                >
                                                    <Undo2 data-icon="inline-start" />
                                                    Zurückziehen
                                                </Button>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={publish}
                                                >
                                                    <Send data-icon="inline-start" />
                                                    Veröffentlichen
                                                </Button>
                                            )}
                                            {!can.archive ? null : post.archived_at ? (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={unarchive}
                                                >
                                                    <RotateCcw data-icon="inline-start" />
                                                    Wieder aktivieren
                                                </Button>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={archive}
                                                >
                                                    <Archive data-icon="inline-start" />
                                                    Archivieren
                                                </Button>
                                            )}
                                        </div>
                                    </>
                                ) : (
                                    <p className="text-muted-foreground text-sm">Neue Beiträge werden zunächst als Entwurf gespeichert.</p>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Headerbild</CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {headerPreviewUrl ? (
                                    <div className="border-border overflow-hidden rounded-md border">
                                        <img
                                            src={headerPreviewUrl}
                                            alt={headerFileName ?? 'Headerbild'}
                                            className="aspect-[16/9] w-full object-cover"
                                        />
                                    </div>
                                ) : (
                                    <div className="bg-muted/40 text-muted-foreground flex aspect-[16/9] items-center justify-center rounded-md border border-dashed px-4 text-center text-sm">
                                        Kein Headerbild
                                    </div>
                                )}

                                <input
                                    id="post-header-image"
                                    name="header_image"
                                    type="file"
                                    accept="image/*"
                                    className="sr-only"
                                    onChange={handleHeaderSelection}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                    >
                                        <label
                                            htmlFor="post-header-image"
                                            className="cursor-pointer"
                                        >
                                            <ImagePlus data-icon="inline-start" />
                                            Bild wählen
                                        </label>
                                    </Button>
                                    {headerPreviewUrl ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={removeHeader}
                                        >
                                            <Trash2 data-icon="inline-start" />
                                            Entfernen
                                        </Button>
                                    ) : null}
                                </div>
                                {headerError ? <p className="text-base/6 text-red-600 sm:text-sm/6 dark:text-red-500">{headerError}</p> : null}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Video</CardTitle>
                                <CardDescription>
                                    Für Rückblicke und Clips in der App: eine MP4- oder MOV-Datei, oder die URL eines Streams (HLS).
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {videoPreviewUrl ? (
                                    <div className="border-border overflow-hidden rounded-md border bg-black">
                                        <video
                                            key={videoPreviewUrl}
                                            src={videoPreviewUrl}
                                            poster={posterPreviewUrl ?? undefined}
                                            controls
                                            playsInline
                                            preload="metadata"
                                            className="mx-auto max-h-80 w-full"
                                            onLoadedMetadata={(event) => {
                                                if (form.data.video_width === '' && event.currentTarget.videoWidth > 0) {
                                                    applyVideoMetadata({
                                                        width: event.currentTarget.videoWidth,
                                                        height: event.currentTarget.videoHeight,
                                                        duration: Number.isFinite(event.currentTarget.duration)
                                                            ? Math.round(event.currentTarget.duration * 10) / 10
                                                            : 0,
                                                    });
                                                }
                                            }}
                                        />
                                    </div>
                                ) : (
                                    <div className="bg-muted/40 text-muted-foreground flex aspect-[16/9] items-center justify-center rounded-md border border-dashed px-4 text-center text-sm">
                                        Kein Video
                                    </div>
                                )}
                                {videoFileName ? <p className="text-muted-foreground truncate text-sm">{videoFileName}</p> : null}

                                <input
                                    id="post-video"
                                    name="video"
                                    type="file"
                                    accept="video/mp4,video/quicktime"
                                    className="sr-only"
                                    onChange={handleVideoSelection}
                                />
                                <input
                                    id="post-video-poster"
                                    name="video_poster"
                                    type="file"
                                    accept="image/*"
                                    className="sr-only"
                                    onChange={handlePosterSelection}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                    >
                                        <label
                                            htmlFor="post-video"
                                            className="cursor-pointer"
                                        >
                                            <Video data-icon="inline-start" />
                                            Video wählen
                                        </label>
                                    </Button>
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                    >
                                        <label
                                            htmlFor="post-video-poster"
                                            className="cursor-pointer"
                                        >
                                            <ImagePlus data-icon="inline-start" />
                                            Vorschaubild
                                        </label>
                                    </Button>
                                    {hasPoster ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={removePoster}
                                        >
                                            <Trash2 data-icon="inline-start" />
                                            Vorschaubild entfernen
                                        </Button>
                                    ) : null}
                                    {videoPreviewUrl ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={removeVideo}
                                        >
                                            <Trash2 data-icon="inline-start" />
                                            Video entfernen
                                        </Button>
                                    ) : null}
                                </div>

                                <Field data-invalid={Boolean(form.errors.video_url) || undefined}>
                                    <Label htmlFor="post-video-url">Video-URL</Label>
                                    <Input
                                        id="post-video-url"
                                        name="video_url"
                                        type="url"
                                        placeholder="https://…/master.m3u8"
                                        value={form.data.video_url}
                                        onChange={(event) => handleVideoUrl(event.target.value)}
                                        invalid={Boolean(form.errors.video_url)}
                                        aria-invalid={Boolean(form.errors.video_url)}
                                    />
                                </Field>

                                <div className="grid grid-cols-3 gap-3">
                                    <Field>
                                        <Label htmlFor="post-video-width">Breite (px)</Label>
                                        <Input
                                            id="post-video-width"
                                            name="video_width"
                                            type="number"
                                            min={1}
                                            value={form.data.video_width}
                                            onChange={(event) => form.setData('video_width', event.target.value)}
                                        />
                                    </Field>
                                    <Field>
                                        <Label htmlFor="post-video-height">Höhe (px)</Label>
                                        <Input
                                            id="post-video-height"
                                            name="video_height"
                                            type="number"
                                            min={1}
                                            value={form.data.video_height}
                                            onChange={(event) => form.setData('video_height', event.target.value)}
                                        />
                                    </Field>
                                    <Field>
                                        <Label htmlFor="post-video-duration">Dauer (s)</Label>
                                        <Input
                                            id="post-video-duration"
                                            name="video_duration"
                                            type="number"
                                            min={0}
                                            step="0.1"
                                            value={form.data.video_duration}
                                            onChange={(event) => form.setData('video_duration', event.target.value)}
                                        />
                                    </Field>
                                </div>
                                <p className="text-base/6 text-zinc-500 sm:text-sm/6 dark:text-zinc-400">
                                    Größe und Dauer werden aus dem Video gelesen. Bei einem Stream, den der Browser nicht abspielt, bitte von Hand
                                    eintragen.
                                </p>
                                {videoError ? <p className="text-base/6 text-red-600 sm:text-sm/6 dark:text-red-500">{videoError}</p> : null}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Feeds</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Fieldset>
                                    <Legend className="sr-only">Feed-Zuordnung</Legend>
                                    <p className="text-base/6 text-zinc-500 sm:text-sm/6 dark:text-zinc-400">
                                        Wähle die Sammlungen, in denen dieser Beitrag erscheinen soll.
                                    </p>
                                    {availableFeeds.length === 0 ? (
                                        <Empty className="bg-muted/20 mt-4 border py-8">
                                            <EmptyHeader>
                                                <EmptyTitle>Keine Feeds</EmptyTitle>
                                                <EmptyDescription>Es gibt noch keine Feeds.</EmptyDescription>
                                            </EmptyHeader>
                                        </Empty>
                                    ) : (
                                        <div className="mt-4 grid gap-2">
                                            {availableFeeds.map((feed) => {
                                                const feedControlId = `post-feed-${feed.id}`;

                                                return (
                                                    <label
                                                        key={feed.id}
                                                        htmlFor={feedControlId}
                                                        className="border-border bg-background hover:bg-muted/50 flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm transition-colors"
                                                    >
                                                        <Checkbox
                                                            id={feedControlId}
                                                            name="feed_ids[]"
                                                            checked={selectedFeedIds.has(feed.id)}
                                                            onCheckedChange={(checked) => updateFeedSelection(feed.id, checked === true)}
                                                        />
                                                        <span className="min-w-0">
                                                            <span className="text-foreground block truncate font-medium">{feed.name}</span>
                                                            {feed.identifier ? (
                                                                <span className="text-muted-foreground block truncate text-xs">
                                                                    {feed.identifier}
                                                                </span>
                                                            ) : null}
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    )}
                                    {form.errors.feed_ids ? (
                                        <p className="mt-3 text-base/6 text-red-600 sm:text-sm/6 dark:text-red-500">{form.errors.feed_ids}</p>
                                    ) : null}
                                </Fieldset>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Details</CardTitle>
                                <CardDescription>Slug und externe Weiterleitung.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <FieldGroup>
                                    <div className="grid gap-4">
                                        <Field data-invalid={Boolean(form.errors.slug) || undefined}>
                                            <Label htmlFor="post-slug">Post-Slug</Label>
                                            <Input
                                                id="post-slug"
                                                name="slug"
                                                value={form.data.slug}
                                                onChange={(event) => form.setData('slug', event.target.value)}
                                                invalid={Boolean(form.errors.slug)}
                                                aria-invalid={Boolean(form.errors.slug)}
                                            />
                                            {form.errors.slug ? <ErrorMessage>{form.errors.slug}</ErrorMessage> : null}
                                        </Field>

                                        <Field data-invalid={Boolean(form.errors.external_href) || undefined}>
                                            <Label htmlFor="post-external-url">Externe URL</Label>
                                            <Input
                                                id="post-external-url"
                                                name="external_href"
                                                type="url"
                                                value={form.data.external_href}
                                                onChange={(event) => form.setData('external_href', event.target.value)}
                                                invalid={Boolean(form.errors.external_href)}
                                                aria-invalid={Boolean(form.errors.external_href)}
                                            />
                                            {form.errors.external_href ? <ErrorMessage>{form.errors.external_href}</ErrorMessage> : null}
                                        </Field>

                                        {post?.page_id ? <p className="text-muted-foreground text-xs">Page-ID: {post.page_id}</p> : null}
                                    </div>
                                </FieldGroup>
                            </CardContent>
                        </Card>
                    </aside>
                </form>
            </div>
        </CmsLayout>
    );
}
