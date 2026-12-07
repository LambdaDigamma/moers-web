import { ACCEPTED_IMAGE_TYPES, useAssetUploads, useFileDrop } from '@/components/content/asset-upload';
import { contentRequest, useContentEditor } from '@/components/content/editor-context';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Input, InputGroup } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { Modal, ModalDescription, ModalFooter, ModalHeader, type ModalRef, ModalTitle, visitModal } from '@inertiaui/modal-react';
import { Check, ChevronRight, CircleAlert, Image, Images, LayoutGrid, List, LoaderCircle, Search, Upload, X } from 'lucide-react';
import { type ChangeEvent, type CSSProperties, useEffect, useId, useRef, useState } from 'react';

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

function fileSize(bytes: number | null): string {
    if (bytes === null) {
        return '—';
    }

    const megabytes = bytes >= 1_000_000;

    return new Intl.NumberFormat('de-DE', { style: 'unit', unit: megabytes ? 'megabyte' : 'kilobyte', maximumFractionDigits: 1 }).format(
        bytes / (megabytes ? 1_000_000 : 1_000),
    );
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
    disabled,
    view,
    onToggle,
    onChoose,
}: {
    asset: AssetData;
    selected: boolean;
    disabled: boolean;
    view: View;
    onToggle: () => void;
    onChoose: () => void;
}) {
    const selection = (
        <span
            aria-hidden="true"
            className={cn(
                'flex size-5 shrink-0 items-center justify-center rounded-full border shadow-xs',
                selected ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-background/90',
                view === 'grid' && 'absolute top-2 left-2',
            )}
        >
            {selected && <Check className="size-3.5" />}
        </span>
    );

    if (view === 'list') {
        return (
            <TableRow data-state={selected ? 'selected' : undefined}>
                <TableCell className="p-0">
                    <button
                        type="button"
                        aria-label={`${asset.basename} auswählen`}
                        aria-pressed={selected}
                        disabled={disabled}
                        onClick={onToggle}
                        onDoubleClick={onChoose}
                        className="focus-visible:ring-ring/50 flex w-full min-w-0 items-center gap-3 p-3 text-left outline-none focus-visible:ring-[3px] focus-visible:ring-inset disabled:opacity-40 sm:p-4"
                    >
                        {selection}
                        <img
                            src={asset.previewUrl}
                            alt=""
                            loading="lazy"
                            className="bg-muted size-10 shrink-0 rounded-md object-contain"
                        />
                        <span className="grid min-w-0 gap-1">
                            <span className="truncate font-medium">{asset.basename}</span>
                            <span className="text-muted-foreground truncate text-xs">{asset.alt || 'Alternativtext fehlt'}</span>
                        </span>
                    </button>
                </TableCell>
                <TableCell className="text-muted-foreground hidden text-xs whitespace-nowrap sm:table-cell">{dimensions(asset) ?? '—'}</TableCell>
                <TableCell className="text-muted-foreground text-right text-xs whitespace-nowrap">{fileSize(asset.size)}</TableCell>
            </TableRow>
        );
    }

    return (
        <li className="min-w-0">
            <button
                type="button"
                aria-label={`${asset.basename} auswählen`}
                aria-pressed={selected}
                disabled={disabled}
                onClick={onToggle}
                onDoubleClick={onChoose}
                className="group focus-visible:ring-ring/50 block w-full rounded-lg text-left outline-none focus-visible:ring-[3px] focus-visible:ring-offset-4 disabled:opacity-40"
            >
                <span
                    className={cn(
                        'bg-muted/30 relative flex aspect-square items-center justify-center rounded-lg border p-2 transition-[border-color,box-shadow]',
                        selected ? 'border-primary ring-primary ring-2' : 'group-hover:border-foreground/30',
                    )}
                >
                    <img
                        src={asset.previewUrl}
                        alt={asset.alt ?? ''}
                        loading="lazy"
                        className="size-full object-contain"
                    />
                    {selection}
                    {!asset.alt && (
                        <span
                            title="Alternativtext fehlt"
                            className="bg-background/90 text-muted-foreground absolute right-2 bottom-2 rounded-md p-1 shadow-xs"
                        >
                            <CircleAlert className="size-3.5" />
                            <span className="sr-only">Alternativtext fehlt</span>
                        </span>
                    )}
                </span>
                <span className="grid gap-1 px-1 pt-3 text-center">
                    <span
                        className="truncate font-mono text-xs"
                        title={asset.basename}
                    >
                        {asset.basename}
                    </span>
                    <span className="text-muted-foreground truncate text-xs">{dimensions(asset) ?? fileSize(asset.size)}</span>
                </span>
            </button>
        </li>
    );
}

/**
 * The organisation's images of a container in a wide library: search, a grid or a list (the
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
            maxWidth="7xl"
            scroll="inside"
            fullscreenBelow="sm"
            partClasses={{
                panel: 'flex h-[min(88dvh,960px)] min-h-0 flex-col gap-0 overflow-hidden p-0 max-sm:h-full',
                body: 'm-0 flex min-h-0 flex-1 flex-col overflow-hidden p-0',
            }}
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
    const [thumbnailSize, setThumbnailSize] = useState(176);
    const [selected, setSelected] = useState<AssetData[]>([]);
    const thumbnailSizeId = useId();
    const fileInput = useRef<HTMLInputElement>(null);
    const { assets, meta, loading, loadingMore, error, loadMore, prepend } = useAssetPages(container, search);
    const gridStyle = { '--asset-thumbnail-size': `${thumbnailSize}px` } as CSSProperties;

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

    const tiles = assets.map((asset) => (
        <AssetTile
            key={asset.id}
            asset={asset}
            view={view}
            selected={selected.some((other) => other.id === asset.id)}
            disabled={max > 1 && selected.length >= max && !selected.some((other) => other.id === asset.id)}
            onToggle={() => toggle(asset)}
            onChoose={() => onPick([asset])}
        />
    ));

    return (
        <div
            className="relative flex h-full min-h-0 flex-col"
            {...drop.props}
        >
            <ModalHeader className="shrink-0 gap-1 border-b px-5 py-5 text-left sm:px-7">
                <div className="flex items-center gap-3 pr-7">
                    <Images
                        className="text-muted-foreground size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <ModalTitle>Mediathek</ModalTitle>
                </div>
                <ModalDescription>
                    {max === 1 ? 'Wähle ein Bild für deinen Inhalt.' : 'Wähle Bilder für deinen Inhalt.'}
                    <span className="hidden sm:inline"> Oder ziehe neue Bilder zum Hochladen hierher.</span>
                </ModalDescription>
            </ModalHeader>

            <div className="flex shrink-0 flex-wrap items-center gap-3 px-5 py-4 sm:px-7">
                <InputGroup className="min-w-0 basis-full sm:max-w-sm sm:flex-1 sm:basis-auto">
                    <Search
                        data-slot="icon"
                        aria-hidden="true"
                    />
                    <Input
                        type="search"
                        aria-label="Bilder suchen"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Dateiname oder Alternativtext suchen …"
                        autoFocus
                    />
                </InputGroup>
                <div className="ml-auto flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => fileInput.current?.click()}
                    >
                        <Upload data-icon="inline-start" />
                        Hochladen
                    </Button>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={view}
                        aria-label="Ansicht"
                        onValueChange={(value) => value && changeView(value as View)}
                    >
                        <ToggleGroupItem
                            value="grid"
                            aria-label="Kacheln"
                        >
                            <LayoutGrid />
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="list"
                            aria-label="Liste"
                        >
                            <List />
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>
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

            <div className="bg-muted/40 flex min-h-0 flex-1 flex-col gap-3 px-3 pb-3 sm:px-5 sm:pb-5">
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
                <div className="flex shrink-0 items-center justify-between gap-3 px-2 pt-3 sm:px-3">
                    <div className="flex min-w-0 items-center gap-2 text-sm">
                        <Images
                            className="text-muted-foreground size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="truncate">Alle Bilder</span>
                        {search && (
                            <>
                                <ChevronRight
                                    className="text-muted-foreground size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span className="text-muted-foreground truncate">Suchergebnisse</span>
                            </>
                        )}
                    </div>
                    {view === 'grid' && (
                        <div className="hidden items-center gap-3 sm:flex">
                            <label
                                htmlFor={thumbnailSizeId}
                                className="text-muted-foreground text-xs"
                            >
                                Vorschaugröße
                            </label>
                            <input
                                id={thumbnailSizeId}
                                type="range"
                                min={128}
                                max={240}
                                step={16}
                                value={thumbnailSize}
                                onChange={(event) => setThumbnailSize(Number(event.target.value))}
                                className="accent-primary w-24"
                            />
                        </div>
                    )}
                </div>
                <div
                    className="bg-background min-h-0 flex-1 overflow-y-auto rounded-xl border shadow-xs"
                    aria-busy={loading}
                >
                    {loading ? (
                        <div
                            className={cn(
                                'grid gap-5 p-4 sm:p-5',
                                view === 'grid' && 'grid-cols-2 sm:grid-cols-[repeat(auto-fill,minmax(var(--asset-thumbnail-size),1fr))]',
                            )}
                            style={view === 'grid' ? gridStyle : undefined}
                            role="status"
                            aria-label="Bilder werden geladen"
                        >
                            {Array.from({ length: 10 }, (_, index) => (
                                <Skeleton
                                    key={index}
                                    className={view === 'grid' ? 'aspect-square' : 'h-16'}
                                />
                            ))}
                        </div>
                    ) : assets.length === 0 ? (
                        <Empty className="h-full">
                            <EmptyHeader>
                                <EmptyMedia variant="icon">{search ? <Search /> : <Image />}</EmptyMedia>
                                <EmptyTitle>{search ? 'Keine Bilder gefunden' : 'Deine Mediathek ist noch leer'}</EmptyTitle>
                                <EmptyDescription>
                                    {search
                                        ? 'Versuche einen anderen Dateinamen oder Alternativtext.'
                                        : 'Lade dein erstes Bild hoch oder ziehe Dateien in dieses Fenster.'}
                                </EmptyDescription>
                            </EmptyHeader>
                            <EmptyContent>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => (search ? setSearch('') : fileInput.current?.click())}
                                >
                                    {search ? 'Suche zurücksetzen' : 'Bild hochladen'}
                                </Button>
                            </EmptyContent>
                        </Empty>
                    ) : view === 'grid' ? (
                        <ul
                            className="grid grid-cols-2 gap-x-4 gap-y-6 p-4 sm:grid-cols-[repeat(auto-fill,minmax(var(--asset-thumbnail-size),1fr))] sm:gap-x-5 sm:p-5"
                            style={gridStyle}
                            aria-label="Bilder"
                        >
                            {tiles}
                        </ul>
                    ) : (
                        <Table
                            className="table-fixed"
                            aria-label="Bilder"
                        >
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Datei</TableHead>
                                    <TableHead className="hidden w-36 sm:table-cell">Abmessungen</TableHead>
                                    <TableHead className="w-24 text-right">Größe</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>{tiles}</TableBody>
                        </Table>
                    )}
                </div>
                <div
                    className="text-muted-foreground flex min-h-8 shrink-0 items-center justify-between gap-3 px-2 text-xs sm:px-3"
                    role="status"
                >
                    <span>{loading ? 'Bilder werden geladen …' : meta ? `${assets.length} von ${meta.total} Bildern` : 'Keine Bilder geladen'}</span>
                    {meta && meta.current_page < meta.last_page && !loading && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={loadingMore}
                            onClick={loadMore}
                        >
                            {loadingMore && (
                                <LoaderCircle
                                    className="animate-spin"
                                    data-icon="inline-start"
                                />
                            )}
                            Mehr laden
                        </Button>
                    )}
                </div>
            </div>

            <ModalFooter className="shrink-0 flex-col items-stretch gap-3 border-t px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-7">
                <div className="flex min-w-0 items-center gap-3">
                    {selected.length > 0 && (
                        <div
                            className="hidden items-center gap-1 sm:flex"
                            aria-hidden="true"
                        >
                            {selected.slice(0, 3).map((asset) => (
                                <img
                                    key={asset.id}
                                    src={asset.previewUrl}
                                    alt=""
                                    className="bg-muted size-9 rounded-md border object-cover"
                                />
                            ))}
                        </div>
                    )}
                    <div
                        className="grid min-w-0 gap-0.5"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        <span className="text-sm font-medium">{selected.length > 0 ? `${selected.length} ausgewählt` : 'Keine Auswahl'}</span>
                        <span className="text-muted-foreground text-xs">
                            {Number.isFinite(max) ? `Bis zu ${max} ${max === 1 ? 'Bild' : 'Bilder'} auswählen` : 'Mehrfachauswahl möglich'}
                        </span>
                    </div>
                    {selected.length > 0 && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Auswahl aufheben"
                            onClick={() => setSelected([])}
                        >
                            <X />
                        </Button>
                    )}
                </div>
                <div className="flex items-center justify-end gap-2">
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
                        {selected.length > 0 ? `${selected.length === 1 ? 'Bild' : `${selected.length} Bilder`} übernehmen` : 'Auswählen'}
                    </Button>
                </div>
            </ModalFooter>

            {drop.dragging && (
                <div
                    className="bg-background border-primary pointer-events-none absolute inset-2 flex flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed"
                    role="status"
                >
                    <Upload className="text-primary size-8" />
                    <p className="font-medium">Zum Hochladen loslassen</p>
                    <p className="text-muted-foreground text-sm">JPEG, PNG, WebP oder GIF</p>
                </div>
            )}
        </div>
    );
}
