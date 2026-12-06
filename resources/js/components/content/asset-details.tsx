import { contentRequest, useContentEditor } from '@/components/content/editor-context';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { LoaderCircle, RotateCcw } from 'lucide-react';
import { type FormEvent, type KeyboardEvent, type MouseEvent, useState } from 'react';

type AssetData = Modules.Content.Data.AssetData;

/** Where the apps keep an image's subject when they crop it: percentages from the top left, and a zoom. */
interface FocalPoint {
    x: number;
    y: number;
    zoom: number;
}

const CENTRE: FocalPoint = { x: 50, y: 50, zoom: 1 };

/** The crops the apps use most, to see the focal point at work. */
const EXAMPLE_CROPS = [
    { label: 'Hochformat', aspect: 'aspect-[9/16]' },
    { label: 'Breit', aspect: 'aspect-video' },
    { label: 'Quadrat', aspect: 'aspect-square' },
];

/** Reads the stored "x-y-zoom", or nothing when it is unset or malformed. */
export function parseFocus(focus: string | null | undefined): FocalPoint | null {
    const match = /^(\d{1,3})-(\d{1,3})-(\d+(?:\.\d+)?)$/.exec(focus ?? '');

    return match ? { x: Number(match[1]), y: Number(match[2]), zoom: Number(match[3]) } : null;
}

/** Writes the value the server accepts: whole percentages and a zoom from 1 to 10 with two decimals at most. */
export function formatFocus({ x, y, zoom }: FocalPoint): string {
    const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

    return `${Math.round(clamp(x, 0, 100))}-${Math.round(clamp(y, 0, 100))}-${Number(clamp(zoom, 1, 10).toFixed(2))}`;
}

function cropStyle({ x, y, zoom }: FocalPoint) {
    return { objectPosition: `${x}% ${y}%`, transform: `scale(${zoom})`, transformOrigin: `${x}% ${y}%` };
}

/**
 * Sets the focal point by clicking the image (or moving it with the arrow keys) and the zoom
 * with a slider, and shows three example crops with it.
 */
function FocalPointEditor({ asset, value, onChange }: { asset: AssetData; value: FocalPoint | null; onChange: (value: FocalPoint | null) => void }) {
    const point = value ?? CENTRE;

    const place = (event: MouseEvent<HTMLDivElement>) => {
        const box = event.currentTarget.getBoundingClientRect();
        onChange({ ...point, x: ((event.clientX - box.left) / box.width) * 100, y: ((event.clientY - box.top) / box.height) * 100 });
    };

    const nudge = (event: KeyboardEvent<HTMLDivElement>) => {
        const step = event.shiftKey ? 10 : 1;
        const moves: Record<string, Partial<FocalPoint>> = {
            ArrowLeft: { x: Math.max(0, point.x - step) },
            ArrowRight: { x: Math.min(100, point.x + step) },
            ArrowUp: { y: Math.max(0, point.y - step) },
            ArrowDown: { y: Math.min(100, point.y + step) },
        };

        if (moves[event.key]) {
            event.preventDefault();
            onChange({ ...point, ...moves[event.key] });
        }
    };

    return (
        <div className="grid gap-3">
            <div className="flex items-center justify-between gap-2">
                <Label>Fokuspunkt</Label>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="h-7 px-2 text-xs"
                    disabled={value === null}
                    onClick={() => onChange(null)}
                >
                    <RotateCcw className="size-3.5" />
                    Zurücksetzen
                </Button>
            </div>
            <div className="bg-muted flex justify-center rounded-md">
                <div
                    role="group"
                    tabIndex={0}
                    aria-label={`Fokuspunkt bei ${Math.round(point.x)} % von links und ${Math.round(point.y)} % von oben. Klicken oder mit den Pfeiltasten verschieben.`}
                    className="focus-visible:ring-ring/50 relative cursor-crosshair rounded outline-none focus-visible:ring-[3px]"
                    onClick={place}
                    onKeyDown={nudge}
                >
                    <img
                        src={asset.previewUrl}
                        alt={asset.alt ?? ''}
                        draggable={false}
                        className="block max-h-64 w-auto rounded select-none"
                    />
                    <span
                        aria-hidden="true"
                        className={cn(
                            'pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-[0_0_0_1px_rgb(0_0_0/0.5)]',
                            value === null && 'opacity-60',
                        )}
                        style={{ left: `${point.x}%`, top: `${point.y}%` }}
                    >
                        <span className="absolute inset-[7px] rounded-full bg-white" />
                    </span>
                </div>
            </div>
            <div className="flex items-center gap-3">
                <Label
                    htmlFor={`asset-zoom-${asset.id}`}
                    className="shrink-0 text-xs font-normal"
                >
                    Zoom
                </Label>
                <input
                    id={`asset-zoom-${asset.id}`}
                    type="range"
                    min={1}
                    max={10}
                    step={0.1}
                    value={point.zoom}
                    onChange={(event) => onChange({ ...point, zoom: Number(event.target.value) })}
                    className="accent-primary flex-1"
                />
                <span className="text-muted-foreground w-10 text-right text-xs tabular-nums">{point.zoom.toFixed(1)}×</span>
            </div>
            <div className="grid grid-cols-[1fr_2fr_1.3fr] items-end gap-3">
                {EXAMPLE_CROPS.map((crop) => (
                    <figure
                        key={crop.label}
                        className="grid gap-1"
                    >
                        <div className={cn('bg-muted overflow-hidden rounded', crop.aspect)}>
                            <img
                                src={asset.previewUrl}
                                alt=""
                                className="size-full object-cover"
                                style={cropStyle(point)}
                            />
                        </div>
                        <figcaption className="text-muted-foreground text-center text-xs">{crop.label}</figcaption>
                    </figure>
                ))}
            </div>
            <p className="text-muted-foreground text-xs">
                {value === null ? 'Ohne Fokuspunkt schneiden die Apps um die Mitte.' : `Gespeichert als ${formatFocus(point)}.`}
            </p>
        </div>
    );
}

/** Alternative text, credits and focal point of an asset; they apply wherever it is used. */
export function AssetDetails({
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
    const [focus, setFocus] = useState<FocalPoint | null>(() => parseFocus(asset.focus));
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
                    focus: focus === null ? null : formatFocus(focus),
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
            <FocalPointEditor
                asset={asset}
                value={focus}
                onChange={setFocus}
            />
            <div className="grid gap-2">
                <Label htmlFor={`asset-alt-${asset.id}`}>Alternativtext</Label>
                <Input
                    id={`asset-alt-${asset.id}`}
                    value={alt}
                    maxLength={500}
                    onChange={(event) => setAlt(event.target.value)}
                    placeholder="Was auf dem Bild zu sehen ist"
                    autoFocus={!asset.alt}
                />
                <p className="text-muted-foreground text-xs">Wird vorgelesen, wenn jemand das Bild nicht sieht.</p>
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
