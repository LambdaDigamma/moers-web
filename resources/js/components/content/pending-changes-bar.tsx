import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { LoaderCircle, TriangleAlert } from 'lucide-react';

/**
 * A dark bar floating at the bottom of the window while there are unsaved changes, with the
 * count, resetting and saving, as in 24doors.
 */
export function PendingChangesBar({
    changeCount,
    processing,
    canSave,
    onReset,
    onSave,
}: {
    changeCount: number;
    processing: boolean;
    canSave: boolean;
    onReset: () => void;
    onSave: () => void;
}) {
    const visible = changeCount > 0;
    const message = changeCount === 1 ? '1 ungespeicherte Änderung' : `${changeCount} ungespeicherte Änderungen`;

    return (
        <div
            className={cn(
                'pointer-events-none fixed inset-x-3 bottom-4 z-40 mx-auto w-fit max-w-[calc(100vw-1.5rem)] transition duration-200 ease-out motion-reduce:transition-none',
                visible ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0',
            )}
            aria-hidden={!visible}
            inert={!visible}
        >
            <div
                role="region"
                aria-label="Ungespeicherte Änderungen"
                data-focus-trap-include
                className="pointer-events-auto grid min-h-12 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 rounded-xl bg-zinc-900 py-2 pr-2 pl-3.5 text-sm text-zinc-100 shadow-lg ring-1 ring-black/10 dark:bg-zinc-800 dark:ring-white/10"
            >
                <div className="flex min-w-0 items-center gap-2 tabular-nums">
                    <TriangleAlert className="size-4 shrink-0 text-amber-400" />
                    <span
                        role="status"
                        aria-live="polite"
                        className="truncate"
                    >
                        {visible ? message : ''}
                    </span>
                </div>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        className="h-8 border border-zinc-700 bg-zinc-800 text-zinc-100 hover:bg-zinc-700 dark:bg-zinc-700 dark:hover:bg-zinc-600"
                        disabled={processing}
                        onClick={onReset}
                    >
                        Zurücksetzen
                    </Button>
                    {canSave && (
                        <Button
                            type="button"
                            size="sm"
                            className="h-8 min-w-24 bg-blue-600 text-white shadow-[inset_0_1px_0_rgb(255_255_255/15%)] hover:bg-blue-500"
                            disabled={processing}
                            aria-keyshortcuts="Meta+S Control+S"
                            onClick={onSave}
                        >
                            {processing ? <LoaderCircle className="size-4 animate-spin" /> : 'Speichern'}
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}
