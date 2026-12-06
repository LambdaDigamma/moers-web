import { hasErrorsBelow, newRowId, type ReplicatorRow, useContentEditor } from '@/components/content/editor-context';
import { Fields } from '@/components/content/field';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { ArrowDown, ArrowUp, ChevronRight, CircleAlert, Plus, Trash2 } from 'lucide-react';
import { Fragment, useState } from 'react';

type RowMeta = Record<string, { meta?: Record<string, unknown> } | undefined>;

function rowsOf(value: unknown): ReplicatorRow[] {
    return Array.isArray(value) ? (value.filter((row) => row && typeof row === 'object') as ReplicatorRow[]) : [];
}

/** A short line that tells rows apart while they are collapsed: their title or heading. */
function summaryOf(row: ReplicatorRow, set: Modules.Content.Data.SetData | undefined): string {
    for (const handle of ['title', 'heading', 'link_title']) {
        const value = row[handle];

        if (typeof value === 'string' && value.trim() !== '') {
            return value;
        }
    }

    const text = set?.fields.find((field) => field.type === 'text' && typeof row[field.handle] === 'string' && row[field.handle] !== '');

    return text ? String(row[text.handle]) : '';
}

/**
 * An ordered list of rows, each of one of the field's sets: add from a grouped menu, collapse,
 * move up and down, switch off (kept but not shown in the apps) and delete after confirming.
 */
export function ReplicatorField({
    field,
    value,
    onChange,
    path,
    meta,
    disabled = false,
}: {
    field: Modules.Content.Data.FieldData;
    value: unknown;
    onChange: (value: ReplicatorRow[]) => void;
    path: string;
    meta?: Record<string, unknown>;
    disabled?: boolean;
}) {
    const { errors } = useContentEditor();
    const rows = rowsOf(value);
    const sets = field.sets ?? [];
    const groups = field.groups ?? [];
    const rowMeta = (meta?.rows ?? {}) as Record<string, RowMeta | undefined>;
    const [open, setOpen] = useState<Record<string, boolean>>({});
    const maxSets = typeof field.config.max_sets === 'number' ? field.config.max_sets : undefined;

    const setOf = (row: ReplicatorRow) => sets.find((set) => set.handle === row.type);

    const add = (set: Modules.Content.Data.SetData) => {
        const row: ReplicatorRow = { ...(set.defaults as Record<string, unknown>), id: newRowId(set.handle), type: set.handle, enabled: true };
        setOpen((current) => ({ ...current, [row.id]: true }));
        onChange([...rows, row]);
    };

    const update = (index: number, changes: Record<string, unknown>) => {
        onChange(rows.map((row, position) => (position === index ? { ...row, ...changes } : row)));
    };

    const move = (index: number, offset: number) => {
        const reordered = [...rows];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(index + offset, 0, moved);
        onChange(reordered);
    };

    const remove = (index: number) => onChange(rows.filter((_, position) => position !== index));

    return (
        <div className="grid gap-3">
            {field.instructions && <p className="text-muted-foreground -mt-1 text-xs">{field.instructions}</p>}

            {rows.length === 0 && (
                <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-center text-sm">Noch keine Blöcke.</p>
            )}

            {rows.map((row, index) => {
                const set = setOf(row);
                const rowPath = `${path}.${index}`;
                const isOpen = open[row.id] ?? false;
                const invalid = hasErrorsBelow(errors, rowPath);
                const summary = summaryOf(row, set);

                return (
                    <Collapsible
                        key={row.id}
                        open={isOpen || invalid}
                        onOpenChange={(next) => setOpen((current) => ({ ...current, [row.id]: next }))}
                        className={cn('bg-card rounded-lg border', invalid && 'border-destructive', !row.enabled && 'opacity-70')}
                    >
                        <div className="flex items-center gap-2 px-3 py-2">
                            <CollapsibleTrigger asChild>
                                <button
                                    type="button"
                                    className="flex min-w-0 flex-1 items-center gap-2 text-left"
                                >
                                    <ChevronRight
                                        className={cn(
                                            'text-muted-foreground size-4 shrink-0 transition-transform',
                                            (isOpen || invalid) && 'rotate-90',
                                        )}
                                    />
                                    <span className="text-sm font-medium">{set?.display ?? row.type}</span>
                                    {summary !== '' && <span className="text-muted-foreground truncate text-sm">{summary}</span>}
                                    {!row.enabled && <Badge variant="secondary">Ausgeblendet</Badge>}
                                    {invalid && <CircleAlert className="text-destructive size-4 shrink-0" />}
                                </button>
                            </CollapsibleTrigger>
                            <label className="text-muted-foreground flex shrink-0 items-center gap-1.5 text-xs">
                                <Checkbox
                                    checked={row.enabled}
                                    onCheckedChange={(checked) => update(index, { enabled: checked === true })}
                                    disabled={disabled}
                                    aria-label="In den Apps zeigen"
                                />
                                Sichtbar
                            </label>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Nach oben"
                                disabled={disabled || index === 0}
                                onClick={() => move(index, -1)}
                            >
                                <ArrowUp className="size-4" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Nach unten"
                                disabled={disabled || index === rows.length - 1}
                                onClick={() => move(index, 1)}
                            >
                                <ArrowDown className="size-4" />
                            </Button>
                            <AlertDialog>
                                <AlertDialogTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Block löschen"
                                        disabled={disabled}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>Block löschen?</AlertDialogTitle>
                                        <AlertDialogDescription>
                                            „{summary || set?.display || row.type}“ verschwindet von der Seite, sobald du speicherst. Zum Ausblenden
                                            reicht „Sichtbar“.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                        <AlertDialogAction
                                            type="button"
                                            className="bg-destructive hover:bg-destructive/90 text-white"
                                            onClick={() => remove(index)}
                                        >
                                            Löschen
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        </div>
                        <CollapsibleContent className="border-t px-4 py-4">
                            {set ? (
                                <Fields
                                    fields={set.fields}
                                    values={row}
                                    onChange={(handle, fieldValue) => update(index, { [handle]: fieldValue })}
                                    pathPrefix={rowPath}
                                    meta={rowMeta[row.id]}
                                    disabled={disabled}
                                />
                            ) : (
                                <p className="text-muted-foreground text-sm">Diesen Blocktyp gibt es nicht mehr. Lösche den Block.</p>
                            )}
                        </CollapsibleContent>
                    </Collapsible>
                );
            })}

            <div>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={disabled || (maxSets !== undefined && rows.length >= maxSets)}
                        >
                            <Plus className="size-4" />
                            Block hinzufügen
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        className="w-72"
                    >
                        {groups.map((group, groupIndex) => {
                            const groupSets = sets.filter((set) => set.group === group.handle);

                            if (groupSets.length === 0) {
                                return null;
                            }

                            return (
                                <Fragment key={group.handle}>
                                    {groupIndex > 0 && <DropdownMenuSeparator />}
                                    <DropdownMenuLabel>{group.display}</DropdownMenuLabel>
                                    <DropdownMenuGroup>
                                        {groupSets.map((set) => (
                                            <DropdownMenuItem
                                                key={set.handle}
                                                onSelect={() => add(set)}
                                                className="flex flex-col items-start gap-0.5"
                                            >
                                                <span>{set.display}</span>
                                                {set.instructions && <span className="text-muted-foreground text-xs">{set.instructions}</span>}
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuGroup>
                                </Fragment>
                            );
                        })}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    );
}
