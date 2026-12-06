import { contentRequest, useContentEditor } from '@/components/content/editor-context';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { ImagePlus, LoaderCircle, Pencil, Search, Upload, X } from 'lucide-react';
import { type ChangeEvent, type FormEvent, useEffect, useRef, useState } from 'react';

type AssetData = Modules.Content.Data.AssetData;

function pathsOf(value: unknown): string[] {
    if (typeof value === 'string' && value !== '') {
        return [value];
    }

    return Array.isArray(value) ? value.filter((path): path is string => typeof path === 'string') : [];
}

/** Alternative text, credits and focus point of an asset; saving always sends all three. */
function AssetDetails({
    asset,
    container,
    onSaved,
    onClose,
}: {
    asset: AssetData;
    container: string;
    onSaved: (asset: AssetData) => void;
    onClose: () => void;
}) {
    const { organisation } = useContentEditor();
    const [alt, setAlt] = useState(asset.alt ?? '');
    const [credits, setCredits] = useState(asset.credits ?? '');
    const [focus, setFocus] = useState(asset.focus ?? '');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const save = async (event: FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setError(null);

        try {
            const saved = await contentRequest<AssetData>(route('organisations.assets.update', { organisation, container, asset: asset.id }), {
                method: 'PUT',
                body: JSON.stringify({
                    alt: alt.trim() === '' ? null : alt,
                    credits: credits.trim() === '' ? null : credits,
                    focus: focus.trim() === '' ? null : focus,
                }),
            });
            onSaved(saved);
            onClose();
        } catch (exception) {
            setError(exception instanceof Error ? exception.message : null);
        } finally {
            setSaving(false);
        }
    };

    return (
        <form
            onSubmit={save}
            className="grid gap-4"
        >
            <img
                src={asset.previewUrl}
                alt={asset.alt ?? ''}
                className="bg-muted max-h-64 w-full rounded-md object-contain"
            />
            <div className="grid gap-2">
                <Label htmlFor={`asset-alt-${asset.id}`}>Alternativtext</Label>
                <Input
                    id={`asset-alt-${asset.id}`}
                    value={alt}
                    maxLength={500}
                    onChange={(event) => setAlt(event.target.value)}
                    placeholder="Was auf dem Bild zu sehen ist"
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`asset-credits-${asset.id}`}>Bildrechte</Label>
                <Input
                    id={`asset-credits-${asset.id}`}
                    value={credits}
                    maxLength={300}
                    onChange={(event) => setCredits(event.target.value)}
                    placeholder="Foto: …"
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`asset-focus-${asset.id}`}>Fokuspunkt</Label>
                <Input
                    id={`asset-focus-${asset.id}`}
                    value={focus}
                    onChange={(event) => setFocus(event.target.value)}
                    placeholder="50-50-1"
                />
                <p className="text-muted-foreground text-xs">x-y-zoom in Prozent, etwa 50-30-1 für die Mitte im oberen Drittel.</p>
            </div>
            <InputError message={error ?? undefined} />
            <div className="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onClose}
                >
                    Abbrechen
                </Button>
                <Button
                    type="submit"
                    disabled={saving}
                >
                    {saving && <LoaderCircle className="size-4 animate-spin" />}
                    Speichern
                </Button>
            </div>
        </form>
    );
}

/** The organisation's images of the container: search, upload and choose. */
function AssetPicker({ container, onPick }: { container: string; onPick: (asset: AssetData) => void }) {
    const { organisation } = useContentEditor();
    const [search, setSearch] = useState('');
    const [assets, setAssets] = useState<AssetData[]>([]);
    const [loading, setLoading] = useState(true);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        let cancelled = false;
        const timeout = window.setTimeout(() => {
            setLoading(true);
            contentRequest<{ data: AssetData[] }>(route('organisations.assets.index', { organisation, container, search: search || undefined }))
                .then((page) => !cancelled && setAssets(page.data))
                .catch((exception: Error) => !cancelled && setError(exception.message))
                .finally(() => !cancelled && setLoading(false));
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timeout);
        };
    }, [organisation, container, search]);

    const upload = async (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (!file) {
            return;
        }

        const body = new FormData();
        body.append('file', file);
        setUploading(true);
        setError(null);

        try {
            onPick(await contentRequest<AssetData>(route('organisations.assets.store', { organisation, container }), { method: 'POST', body }));
        } catch (exception) {
            setError(exception instanceof Error ? exception.message : null);
        } finally {
            setUploading(false);
        }
    };

    return (
        <div className="grid gap-4">
            <div className="flex gap-2">
                <div className="relative flex-1">
                    <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Bilder suchen"
                        className="pl-8"
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={uploading}
                    onClick={() => fileInput.current?.click()}
                >
                    {uploading ? <LoaderCircle className="size-4 animate-spin" /> : <Upload className="size-4" />}
                    Hochladen
                </Button>
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    className="sr-only"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={upload}
                />
            </div>
            <InputError message={error ?? undefined} />
            {loading ? (
                <div className="flex justify-center py-8">
                    <LoaderCircle className="text-muted-foreground size-5 animate-spin" />
                </div>
            ) : assets.length === 0 ? (
                <p className="text-muted-foreground py-8 text-center text-sm">Keine Bilder gefunden. Lade eines hoch.</p>
            ) : (
                <div className="grid max-h-[50vh] grid-cols-2 gap-3 overflow-y-auto sm:grid-cols-3">
                    {assets.map((asset) => (
                        <button
                            key={asset.id}
                            type="button"
                            onClick={() => onPick(asset)}
                            className="hover:ring-primary focus-visible:ring-primary overflow-hidden rounded-md border text-left outline-none hover:ring-2 focus-visible:ring-2"
                        >
                            <img
                                src={asset.previewUrl}
                                alt={asset.alt ?? ''}
                                className="bg-muted aspect-video w-full object-cover"
                                loading="lazy"
                            />
                            <span className="block truncate px-2 py-1 text-xs">{asset.basename}</span>
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Images of the organisation's asset container, stored by their path. */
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
    const [known, setKnown] = useState<Record<string, AssetData>>(() =>
        Object.fromEntries(((meta?.assets ?? []) as AssetData[]).map((asset) => [asset.path, asset])),
    );
    const [picking, setPicking] = useState(false);
    const [editing, setEditing] = useState<AssetData | null>(null);

    const remember = (asset: AssetData) => setKnown((current) => ({ ...current, [asset.path]: asset }));

    const store = (next: string[]) => onChange(single ? (next[0] ?? null) : next);

    const pick = (asset: AssetData) => {
        remember(asset);
        store(single ? [asset.path] : [...paths.filter((path) => path !== asset.path), asset.path]);
        setPicking(false);
    };

    return (
        <div className="grid gap-3">
            {paths.length > 0 && (
                <div className={cn('grid gap-3', !single && 'sm:grid-cols-2')}>
                    {paths.map((path) => {
                        const asset = known[path];

                        return (
                            <div
                                key={path}
                                className="flex items-center gap-3 rounded-md border p-2"
                            >
                                {asset ? (
                                    <img
                                        src={asset.previewUrl}
                                        alt={asset.alt ?? ''}
                                        className="bg-muted size-16 shrink-0 rounded object-cover"
                                    />
                                ) : (
                                    <div className="bg-muted size-16 shrink-0 rounded" />
                                )}
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium">{asset?.basename ?? path}</p>
                                    <p className="text-muted-foreground truncate text-xs">
                                        {asset?.alt ?? (asset ? 'Ohne Alternativtext' : 'Bild nicht gefunden')}
                                    </p>
                                </div>
                                {asset && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Bildangaben bearbeiten"
                                        disabled={disabled}
                                        onClick={() => setEditing(asset)}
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
                                    onClick={() => store(paths.filter((other) => other !== path))}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                        );
                    })}
                </div>
            )}
            {(paths.length < maxFiles || single) && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        onClick={() => setPicking(true)}
                    >
                        <ImagePlus className="size-4" />
                        {single && paths.length > 0 ? 'Anderes Bild wählen' : 'Bild wählen'}
                    </Button>
                </div>
            )}

            <Dialog
                open={picking}
                onOpenChange={setPicking}
            >
                <DialogContent className="sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Bild wählen</DialogTitle>
                        <DialogDescription>Die Bilder dieser Organisation. Neue Bilder werden beim Hochladen gleich gewählt.</DialogDescription>
                    </DialogHeader>
                    {picking && (
                        <AssetPicker
                            container={container}
                            onPick={pick}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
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
