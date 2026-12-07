import { ACCEPTED_IMAGE_TYPES, useAssetUploads, useFileDrop } from '@/components/content/asset-upload';
import { contentRequest, useContentEditor } from '@/components/content/editor-context';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { Modal, ModalDescription, ModalFooter, ModalHeader, type ModalRef, ModalTitle, visitModal } from '@inertiaui/modal-react';
import { Check, CircleAlert, LayoutGrid, List, LoaderCircle, Search, Upload, X } from 'lucide-react';
import { type ChangeEvent, useEffect, useId, useRef, useState } from 'react';

type AssetData = Modules.Content.Data.AssetData;
type View = 'grid' | 'list';

interface AssetPage {
    data: AssetData[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

const VIEW_KEY = 'content.asset-browser.view';

function storedView(): View {
    return window.localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'grid';
}

function dimensions(asset: AssetData): string | null {
    return asset.width && asset.height ? `${asset.width} × ${asset.height}` : null;
}

/** The images of a container, page by page, filtered by a search that waits for typing to pause. */
function useAssetPages(container: string, search: string) {
    const { organisation } = useContentEditor();
    const [assets, setAssets] = useState<AssetData[]>([]);
    const [meta, setMeta] = useState<AssetPage['meta'] | null>(null);
    const [loading, setLoading] = useState(true);
    const [loadingMore, setLoadingMore] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const fetchPage = (page: number) =>
        contentRequest<AssetPage>(route('organisations.assets.index', { organisation, container, search: search || undefined, page }));

    useEffect(() => {
        let cancelled = false;
        const timeout = window.setTimeout(() => {
            setLoading(true);
            setError(null);
            contentRequest<AssetPage>(route('organisations.assets.index', { organisation, container, search: search || undefined }))
                .then((page) => {
                    if (!cancelled) {
                        setAssets(page.data);
                        setMeta(page.meta);
                    }
                })
                .catch((exception: Error) => !cancelled && setError(exception.message))
                .finally(() => !cancelled && setLoading(false));
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timeout);
        };
    }, [organisation, container, search]);

    const loadMore = async () => {
        if (!meta || meta.current_page >= meta.last_page) {
            return;
        }

        setLoadingMore(true);

        try {
            const page = await fetchPage(meta.current_page + 1);
            setAssets((current) => [...current, ...page.data.filter((asset) => !current.some((other) => other.id === asset.id))]);
            setMeta(page.meta);
        } catch (exception) {
            setError(exception instanceof Error ? exception.message : null);
        } finally {
            setLoadingMore(false);
        }
    };

    /** Puts a new upload first, as the server would after a reload. */
    const prepend = (asset: AssetData) => {
        setAssets((current) => [asset, ...current.filter((other) => other.id !== asset.id)]);
        setMeta((current) => (current ? { ...current, total: current.total + 1 } : current));
    };

    return { assets, meta, loading, loadingMore, error, loadMore, prepend };
}

function AssetTile({
    asset,
    selected,
    view,
    onToggle,
    onChoose,
}: {
    asset: AssetData;
    selected: boolean;
    view: View;
    onToggle: () => void;
    onChoose: () => void;
}) {
    const missingAlt = !asset.alt;

    return (
        <button
            type="button"
            aria-pressed={selected}
            onClick={onToggle}
            onDoubleClick={onChoose}
            className={cn(
                'focus-visible:ring-ring/50 relative overflow-hidden rounded-md border text-left outline-none focus-visible:ring-[3px]',
                selected ? 'border-primary ring-primary ring-2' : 'hover:border-foreground/30',
                view === 'list' && 'flex items-center gap-3 p-2',
            )}
        >
            <img
                src={asset.previewUrl}
                alt={asset.alt ?? ''}
                loading="lazy"
                className={cn('bg-muted object-cover', view === 'grid' ? 'aspect-square w-full' : 'size-12 shrink-0 rounded')}
            />
            <span className={cn('grid min-w-0', view === 'grid' ? 'px-2 py-1.5' : 'flex-1')}>
                <span className="truncate text-xs font-medium">{asset.basename}</span>
                <span className="text-muted-foreground truncate text-xs">
                    {missingAlt ? 'Ohne Alternativtext' : view === 'list' ? asset.alt : dimensions(asset)}
                </span>
            </span>
            {view === 'list' && <span className="text-muted-foreground shrink-0 text-xs tabular-nums">{dimensions(asset)}</span>}
            {selected && (
                <span
                    className={cn(
                        'bg-primary text-primary-foreground flex size-5 items-center justify-center rounded-full',
                        view === 'grid' ? 'absolute top-1.5 left-1.5' : 'shrink-0',
                    )}
                >
                    <Check className="size-3.5" />
                </span>
            )}
        </button>
    );
}

/**
 * The organisation's images of a container in a wide drawer: search, a grid or a list (the
 * choice is remembered), more pages on request, and uploading by button or by dropping files,
 * which selects the new images. Up to `max` images are chosen at once.
 */
export function AssetBrowser({
    open,
    onOpenChange,
    container,
    max,
    onPick,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    container: string;
    /** How many images may be chosen; 1 replaces the selection on every click. */
    max: number;
    onPick: (assets: AssetData[]) => void;
}) {
    const modalName = `asset-browser-${useId()}`;
    const modalRef = useRef<ModalRef>(null);
    const wasOpen = useRef(false);

    useEffect(() => {
        if (open === wasOpen.current) {
            return;
        }

        wasOpen.current = open;

        if (open) {
            void visitModal(`#${modalName}`);
        } else {
            void modalRef.current?.close();
        }
    }, [open, modalName]);

    return (
        <Modal
            ref={modalRef}
            name={modalName}
            slideover
            maxWidth="3xl"
            fullscreenBelow="sm"
            partClasses={{ panel: 'h-full min-h-0 gap-0 p-0', body: 'm-0 flex min-h-0 flex-1 flex-col overflow-hidden p-0' }}
            onClose={() => onOpenChange(false)}
        >
            {open && (
                <BrowserBody
                    container={container}
                    max={max}
                    onCancel={() => onOpenChange(false)}
                    onPick={onPick}
                />
            )}
        </Modal>
    );
}

function BrowserBody({
    container,
    max,
    onCancel,
    onPick,
}: {
    container: string;
    max: number;
    onCancel: () => void;
    onPick: (assets: AssetData[]) => void;
}) {
    const [search, setSearch] = useState('');
    const [view, setView] = useState<View>(storedView);
    const [selected, setSelected] = useState<AssetData[]>([]);
    const fileInput = useRef<HTMLInputElement>(null);
    const { assets, meta, loading, loadingMore, error, loadMore, prepend } = useAssetPages(container, search);

    const select = (asset: AssetData) =>
        setSelected((current) =>
            max === 1 ? [asset] : current.length < max ? [...current.filter((other) => other.id !== asset.id), asset] : current,
        );

    const uploads = useAssetUploads(container, (asset) => {
        prepend(asset);
        select(asset);
    });
    const drop = useFileDrop(uploads.upload);

    const toggle = (asset: AssetData) =>
        selected.some((other) => other.id === asset.id) ? setSelected((current) => current.filter((other) => other.id !== asset.id)) : select(asset);

    const changeView = (next: View) => {
        setView(next);
        window.localStorage.setItem(VIEW_KEY, next);
    };

    const chooseFiles = (event: ChangeEvent<HTMLInputElement>) => {
        uploads.upload(Array.from(event.target.files ?? []));
        event.target.value = '';
    };

    return (
        <div
            className="relative flex h-full min-h-0 flex-col"
            {...drop.props}
        >
            <ModalHeader className="border-b p-4">
                <ModalTitle>Bild wählen</ModalTitle>
                <ModalDescription>Die Bilder dieser Organisation. Zum Hochladen Dateien hierher ziehen.</ModalDescription>
                <div className="flex gap-2 pt-2">
                    <div className="relative flex-1">
                        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Bilder suchen"
                            className="pl-8"
                            autoFocus
                        />
                    </div>
                    <div className="flex rounded-md border p-0.5">
                        {(
                            [
                                ['grid', LayoutGrid, 'Kacheln'],
                                ['list', List, 'Liste'],
                            ] as const
                        ).map(([value, Icon, label]) => (
                            <Button
                                key={value}
                                type="button"
                                variant={view === value ? 'secondary' : 'ghost'}
                                size="icon"
                                className="size-8"
                                aria-label={label}
                                aria-pressed={view === value}
                                onClick={() => changeView(value)}
                            >
                                <Icon className="size-4" />
                            </Button>
                        ))}
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => fileInput.current?.click()}
                    >
                        <Upload className="size-4" />
                        Hochladen
                    </Button>
                    <input
                        ref={fileInput}
                        type="file"
                        accept={ACCEPTED_IMAGE_TYPES.join(',')}
                        multiple={max > 1}
                        className="sr-only"
                        tabIndex={-1}
                        aria-hidden="true"
                        onChange={chooseFiles}
                    />
                </div>
            </ModalHeader>

            <div className="min-h-0 flex-1 overflow-y-auto p-4">
                {uploads.pending.length > 0 && (
                    <ul className="mb-4 grid gap-1.5">
                        {uploads.pending.map((upload) => (
                            <li
                                key={upload.id}
                                className={cn('flex items-center gap-2 rounded-md border px-3 py-2 text-sm', upload.error && 'border-destructive')}
                            >
                                {upload.error ? (
                                    <CircleAlert className="text-destructive size-4 shrink-0" />
                                ) : (
                                    <LoaderCircle className="text-muted-foreground size-4 shrink-0 animate-spin" />
                                )}
                                <span className="min-w-0 flex-1 truncate">{upload.name}</span>
                                <span className={cn('shrink-0 text-xs', upload.error ? 'text-destructive' : 'text-muted-foreground')}>
                                    {upload.error ?? 'wird hochgeladen …'}
                                </span>
                                {upload.error && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-6"
                                        aria-label="Meldung schließen"
                                        onClick={() => uploads.dismiss(upload.id)}
                                    >
                                        <X className="size-3.5" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <InputError message={error ?? undefined} />
                {loading ? (
                    <div className={cn('grid gap-3', view === 'grid' ? 'grid-cols-3 sm:grid-cols-4' : 'grid-cols-1')}>
                        {Array.from({ length: 8 }, (_, index) => (
                            <Skeleton
                                key={index}
                                className={view === 'grid' ? 'aspect-square' : 'h-16'}
                            />
                        ))}
                    </div>
                ) : assets.length === 0 ? (
                    <p className="text-muted-foreground py-12 text-center text-sm">
                        {search ? 'Keine passenden Bilder.' : 'Noch keine Bilder. Lade eines hoch oder ziehe Dateien hierher.'}
                    </p>
                ) : (
                    <div className={cn('grid gap-3', view === 'grid' ? 'grid-cols-3 sm:grid-cols-4' : 'grid-cols-1')}>
                        {assets.map((asset) => (
                            <AssetTile
                                key={asset.id}
                                asset={asset}
                                view={view}
                                selected={selected.some((other) => other.id === asset.id)}
                                onToggle={() => toggle(asset)}
                                onChoose={() => onPick([asset])}
                            />
                        ))}
                    </div>
                )}
                {meta && meta.current_page < meta.last_page && !loading && (
                    <div className="mt-4 flex flex-col items-center gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={loadingMore}
                            onClick={loadMore}
                        >
                            {loadingMore && <LoaderCircle className="size-4 animate-spin" />}
                            Mehr laden
                        </Button>
                        <span className="text-muted-foreground text-xs">
                            {assets.length} von {meta.total} Bildern
                        </span>
                    </div>
                )}
            </div>

            <ModalFooter className="flex-row items-center justify-between border-t p-4">
                <span className="text-muted-foreground text-sm">
                    {Number.isFinite(max) ? `${selected.length}/${max} ausgewählt` : `${selected.length} ausgewählt`}
                </span>
                <span className="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onCancel}
                    >
                        Abbrechen
                    </Button>
                    <Button
                        type="button"
                        disabled={selected.length === 0}
                        onClick={() => onPick(selected)}
                    >
                        Auswählen
                    </Button>
                </span>
            </ModalFooter>

            {drop.dragging && (
                <div className="bg-background/85 border-primary pointer-events-none absolute inset-2 z-10 flex flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed">
                    <Upload className="text-primary size-8" />
                    <p className="font-medium">Zum Hochladen loslassen</p>
                </div>
            )}
        </div>
    );
}
