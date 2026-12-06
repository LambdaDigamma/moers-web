import { AssetBrowser } from '@/components/content/asset-browser';
import { AssetDetails } from '@/components/content/asset-details';
import { ACCEPTED_IMAGE_TYPES, useAssetUploads, useFileDrop } from '@/components/content/asset-upload';
import { DragHandle, type SortableItemProps, SortableList } from '@/components/content/sortable-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { CircleAlert, ImagePlus, LoaderCircle, Pencil, Upload, X } from 'lucide-react';
import { type ChangeEvent, useRef, useState } from 'react';

type AssetData = Modules.Content.Data.AssetData;

function pathsOf(value: unknown): string[] {
    if (typeof value === 'string' && value !== '') {
        return [value];
    }

    return Array.isArray(value) ? value.filter((path): path is string => typeof path === 'string') : [];
}

function AssetRow({
    path,
    asset,
    disabled,
    sortable,
    onEdit,
    onRemove,
}: {
    path: string;
    asset: AssetData | undefined;
    disabled: boolean;
    sortable?: SortableItemProps;
    onEdit: () => void;
    onRemove: () => void;
}) {
    return (
        <div
            {...sortable?.containerProps}
            className={cn('bg-card flex items-center gap-3 rounded-md border p-2', sortable?.isDragging && 'shadow-lg')}
        >
            {sortable && (
                <DragHandle
                    {...sortable.handleProps}
                    label={`${asset?.basename ?? path} verschieben`}
                    disabled={disabled}
                />
            )}
            {asset ? (
                <img
                    src={asset.previewUrl}
                    alt={asset.alt ?? ''}
                    className="bg-muted size-16 shrink-0 rounded object-cover"
                />
            ) : (
                <div className="bg-muted size-16 shrink-0 rounded" />
            )}
            <div className="grid min-w-0 flex-1 gap-1">
                <p className="truncate text-sm font-medium">{asset?.basename ?? path}</p>
                {!asset ? (
                    <p className="text-muted-foreground text-xs">Bild nicht gefunden</p>
                ) : asset.alt ? (
                    <p className="text-muted-foreground truncate text-xs">{asset.alt}</p>
                ) : (
                    <button
                        type="button"
                        className="w-fit"
                        disabled={disabled}
                        onClick={onEdit}
                    >
                        <Badge
                            variant="outline"
                            className="border-amber-500/50 text-amber-700 dark:text-amber-400"
                        >
                            <CircleAlert />
                            Alt-Text fehlt
                        </Badge>
                    </button>
                )}
            </div>
            {asset && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Bildangaben bearbeiten"
                    disabled={disabled}
                    onClick={onEdit}
                >
                    <Pencil className="size-4" />
                </Button>
            )}
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Bild entfernen"
                disabled={disabled}
                onClick={onRemove}
            >
                <X className="size-4" />
            </Button>
        </div>
    );
}

/**
 * Images of the organisation's asset container, stored by their path. Images are chosen in the
 * browser or dropped onto the field to upload them; several are ordered by dragging. An image
 * without alternative text says so and opens its details.
 */
export function AssetsField({
    field,
    value,
    onChange,
    meta,
    disabled = false,
}: {
    field: Modules.Content.Data.FieldData;
    value: unknown;
    onChange: (value: string | string[] | null) => void;
    meta?: Record<string, unknown>;
    disabled?: boolean;
}) {
    const container = String(field.config.container ?? meta?.container ?? 'pages');
    const single = field.config.max_files === 1;
    const maxFiles = typeof field.config.max_files === 'number' ? field.config.max_files : Infinity;
    const paths = pathsOf(value);
    const latestPaths = useRef(paths);
    latestPaths.current = paths;
    const [known, setKnown] = useState<Record<string, AssetData>>(() =>
        Object.fromEntries(((meta?.assets ?? []) as AssetData[]).map((asset) => [asset.path, asset])),
    );
    const [browsing, setBrowsing] = useState(false);
    const [editing, setEditing] = useState<AssetData | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    const remember = (asset: AssetData) => setKnown((current) => ({ ...current, [asset.path]: asset }));

    /** Stores the paths; uploads finishing together each see the others' paths. */
    const store = (next: string[]) => {
        latestPaths.current = next;
        onChange(single ? (next[0] ?? null) : next);
    };

    const add = (assets: AssetData[]) => {
        assets.forEach(remember);
        const added = assets.map((asset) => asset.path);
        store(single ? added.slice(-1) : [...latestPaths.current.filter((path) => !added.includes(path)), ...added].slice(0, maxFiles));
    };

    const uploads = useAssetUploads(container, (asset) => add([asset]));
    const canAdd = !disabled && (single || paths.length < maxFiles);
    const drop = useFileDrop((files) => uploads.upload(single ? files.slice(0, 1) : files.slice(0, maxFiles - paths.length)), !canAdd);

    const chooseFiles = (event: ChangeEvent<HTMLInputElement>) => {
        uploads.upload(Array.from(event.target.files ?? []));
        event.target.value = '';
    };

    const row = (path: string, sortable?: SortableItemProps) => (
        <AssetRow
            key={path}
            path={path}
            asset={known[path]}
            disabled={disabled}
            sortable={sortable}
            onEdit={() => known[path] && setEditing(known[path])}
            onRemove={() => store(paths.filter((other) => other !== path))}
        />
    );

    return (
        <div
            className="relative grid grid-cols-1 gap-3"
            {...drop.props}
        >
            {paths.length > 0 &&
                (single || paths.length === 1 ? (
                    <div className="grid grid-cols-1 gap-2">{paths.map((path) => row(path))}</div>
                ) : (
                    <div className="grid grid-cols-1 gap-2">
                        <SortableList
                            items={paths}
                            idOf={(path) => path}
                            labelOf={(path) => known[path]?.basename ?? path}
                            onReorder={store}
                            disabled={disabled}
                        >
                            {(path, _index, sortable) => row(path, sortable)}
                        </SortableList>
                    </div>
                ))}

            {uploads.pending.map((upload) => (
                <div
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
                </div>
            ))}

            {paths.length === 0 && uploads.pending.length === 0 ? (
                <div className="text-muted-foreground flex flex-col items-center gap-3 rounded-md border border-dashed px-4 py-6 text-center text-sm">
                    <Upload className="size-5" />
                    <span>Bild hierher ziehen oder auswählen</span>
                    <span className="flex flex-wrap justify-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={disabled}
                            onClick={() => setBrowsing(true)}
                        >
                            <ImagePlus className="size-4" />
                            Aus den Bildern wählen
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={disabled}
                            onClick={() => fileInput.current?.click()}
                        >
                            <Upload className="size-4" />
                            Hochladen
                        </Button>
                    </span>
                </div>
            ) : (
                canAdd && (
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setBrowsing(true)}
                        >
                            <ImagePlus className="size-4" />
                            {single && paths.length > 0 ? 'Anderes Bild wählen' : 'Bild wählen'}
                        </Button>
                    </div>
                )
            )}
            <input
                ref={fileInput}
                type="file"
                accept={ACCEPTED_IMAGE_TYPES.join(',')}
                multiple={!single}
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                onChange={chooseFiles}
            />

            {drop.dragging && (
                <div className="bg-background/85 border-primary pointer-events-none absolute -inset-1 z-10 flex items-center justify-center gap-2 rounded-lg border-2 border-dashed text-sm font-medium">
                    <Upload className="text-primary size-4" />
                    Zum Hochladen loslassen
                </div>
            )}

            <AssetBrowser
                open={browsing}
                onOpenChange={setBrowsing}
                container={container}
                max={single ? 1 : maxFiles - paths.length}
                onPick={(assets) => {
                    add(assets);
                    setBrowsing(false);
                }}
            />

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Bildangaben</DialogTitle>
                        <DialogDescription>Gelten überall, wo das Bild verwendet wird.</DialogDescription>
                    </DialogHeader>
                    {editing && (
                        <AssetDetails
                            asset={editing}
                            container={container}
                            onSaved={remember}
                            onClose={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
