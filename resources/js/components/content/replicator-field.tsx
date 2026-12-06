import { newRowId, type ReplicatorRow, useContentEditor } from '@/components/content/editor-context';
import { Fields } from '@/components/content/field';
import { rowPreview } from '@/components/content/previews';
import { SetIcon, SetPicker } from '@/components/content/set-picker';
import { DragHandle, type SortableItemProps, SortableList } from '@/components/content/sortable-list';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { Slot } from '@radix-ui/react-slot';
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    ChevronsDownUp,
    ChevronsUpDown,
    CircleAlert,
    Copy,
    Info,
    MoreHorizontal,
    Plus,
    Trash2,
} from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useState } from 'react';

type RowMeta = Record<string, { meta?: Record<string, unknown> } | undefined>;

function rowsOf(value: unknown): ReplicatorRow[] {
    return Array.isArray(value) ? (value.filter((row) => row && typeof row === 'object') as ReplicatorRow[]) : [];
}

/**
 * A copy of the row with new ids for it and every row of the replicators inside it, and the
 * server's metadata of the original under those ids, so the copy shows its images and picked
 * entries before it is saved.
 */
function duplicate(
    row: ReplicatorRow,
    set: Modules.Content.Data.SetData | undefined,
    meta: RowMeta | undefined,
): { row: ReplicatorRow; meta: RowMeta } {
    const copy: ReplicatorRow = { ...structuredClone(row), id: newRowId(row.type) };
    const copyMeta: RowMeta = meta ? structuredClone(meta) : {};

    for (const field of set?.fields ?? []) {
        if (field.type !== 'replicator' || !Array.isArray(copy[field.handle])) {
            continue;
        }

        const childMeta = (meta?.[field.handle]?.meta?.rows ?? {}) as Record<string, RowMeta | undefined>;
        const rows: Record<string, RowMeta> = {};

        copy[field.handle] = rowsOf(copy[field.handle]).map((child) => {
            const copied = duplicate(
                child,
                field.sets?.find((nested) => nested.handle === child.type),
                childMeta[child.id],
            );
            rows[copied.row.id] = copied.meta;

            return copied.row;
        });
        copyMeta[field.handle] = { meta: { ...copyMeta[field.handle]?.meta, rows } };
    }

    return { row: copy, meta: copyMeta };
}

function errorCount(errors: Record<string, string>, path: string): number {
    return Object.keys(errors).filter((key) => key === path || key.startsWith(`${path}.`)).length;
}

/** The thin line between two blocks where another can be inserted; it shows on hover or focus. */
function InsertPoint({ children }: { children: ReactNode }) {
    return (
        <div className="group/insert relative flex h-4 items-center justify-center">
            <div className="bg-border absolute inset-x-2 top-1/2 h-px opacity-0 transition-opacity group-focus-within/insert:opacity-100 group-hover/insert:opacity-100" />
            <div className="relative opacity-0 transition-opacity group-focus-within/insert:opacity-100 group-hover/insert:opacity-100">
                {children}
            </div>
        </div>
    );
}

interface BlockCardProps {
    row: ReplicatorRow;
    index: number;
    count: number;
    set: Modules.Content.Data.SetData | undefined;
    group: Modules.Content.Data.SetGroupData | undefined;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    errors: number;
    preview: ReturnType<typeof rowPreview>;
    disabled: boolean;
    sortable: SortableItemProps;
    onChange: (changes: Record<string, unknown>) => void;
    onDuplicate: () => void;
    onMove: (offset: number) => void;
    onRemove: () => void;
    children: ReactNode;
}

/**
 * One block: a grip to drag it, its set, a preview while it is collapsed, whether the apps show
 * it, and a menu to open, duplicate, move or delete it. Alt+↑/↓ in its header moves it.
 */
function BlockCard({
    row,
    index,
    count,
    set,
    group,
    open,
    onOpenChange,
    errors,
    preview,
    disabled,
    sortable,
    onChange,
    onDuplicate,
    onMove,
    onRemove,
    children,
}: BlockCardProps) {
    const [confirmingRemoval, setConfirmingRemoval] = useState(false);
    const name = set?.display ?? row.type;

    const keyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        if (!event.altKey || disabled || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
            return;
        }

        const offset = event.key === 'ArrowUp' ? -1 : 1;

        if (index + offset >= 0 && index + offset < count) {
            event.preventDefault();
            onMove(offset);
        }
    };

    return (
        <Collapsible
            open={open}
            onOpenChange={onOpenChange}
            className={cn(
                'bg-card rounded-lg border shadow-xs',
                errors > 0 && 'border-destructive',
                !row.enabled && 'border-dashed',
                sortable.isDragging && 'shadow-lg',
            )}
        >
            <div
                className="flex items-center gap-2 px-2 py-2"
                onKeyDown={keyDown}
            >
                <DragHandle
                    {...sortable.handleProps}
                    label={`${name} verschieben`}
                    disabled={disabled}
                />
                <button
                    type="button"
                    className="flex min-w-0 flex-1 items-center gap-2 text-left"
                    aria-expanded={open}
                    onClick={() => onOpenChange(!open)}
                >
                    <ChevronRight className={cn('text-muted-foreground size-4 shrink-0 transition-transform', open && 'rotate-90')} />
                    <span className={cn('flex min-w-0 items-center gap-2', !row.enabled && 'opacity-60')}>
                        <span className="bg-muted inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium">
                            <SetIcon
                                name={set?.icon ?? group?.icon}
                                className="size-3.5"
                            />
                            {group && <span className="text-muted-foreground">{group.display} ›</span>}
                            {name}
                        </span>
                        {!open && preview.images.length > 0 && (
                            <span className="flex shrink-0 gap-1">
                                {preview.images.map((image) => (
                                    <img
                                        key={image.url}
                                        src={image.url}
                                        alt={image.alt}
                                        className="size-7 rounded object-cover"
                                    />
                                ))}
                            </span>
                        )}
                        {!open && preview.text !== '' && <span className="text-muted-foreground truncate text-sm">{preview.text}</span>}
                    </span>
                </button>
                {set?.instructions && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <span
                                className="text-muted-foreground hidden sm:inline-flex"
                                aria-label={set.instructions}
                            >
                                <Info className="size-4" />
                            </span>
                        </TooltipTrigger>
                        <TooltipContent>{set.instructions}</TooltipContent>
                    </Tooltip>
                )}
                {errors > 0 && (
                    <Badge
                        variant="destructive"
                        className="shrink-0"
                    >
                        <CircleAlert />
                        {errors === 1 ? '1 Fehler' : `${errors} Fehler`}
                    </Badge>
                )}
                <Tooltip>
                    <TooltipTrigger asChild>
                        <span className="flex shrink-0 items-center">
                            <Switch
                                checked={row.enabled}
                                onCheckedChange={(checked) => onChange({ enabled: checked })}
                                disabled={disabled}
                                aria-label="Sichtbar in der App"
                            />
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>{row.enabled ? 'Sichtbar in der App' : 'Ausgeblendet: die Apps zeigen den Block nicht'}</TooltipContent>
                </Tooltip>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={`Aktionen für ${name}`}
                        >
                            <MoreHorizontal className="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={() => onOpenChange(!open)}>
                            {open ? <ChevronsDownUp /> : <ChevronsUpDown />}
                            {open ? 'Zuklappen' : 'Aufklappen'}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            disabled={disabled}
                            onSelect={onDuplicate}
                        >
                            <Copy />
                            Duplizieren
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            disabled={disabled || index === 0}
                            onSelect={() => onMove(-1)}
                        >
                            <ArrowUp />
                            Nach oben
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            disabled={disabled || index === count - 1}
                            onSelect={() => onMove(1)}
                        >
                            <ArrowDown />
                            Nach unten
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            disabled={disabled}
                            onSelect={() => setConfirmingRemoval(true)}
                        >
                            <Trash2 />
                            Löschen
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <CollapsibleContent className="border-t px-4 py-4">{children}</CollapsibleContent>

            <AlertDialog
                open={confirmingRemoval}
                onOpenChange={setConfirmingRemoval}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Block löschen?</AlertDialogTitle>
                        <AlertDialogDescription>
                            „{preview.text || name}“ verschwindet von der Seite, sobald du speicherst. Zum Ausblenden reicht der Schalter „Sichtbar in
                            der App“.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive hover:bg-destructive/90 text-white"
                            onClick={onRemove}
                        >
                            Löschen
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </Collapsible>
    );
}

/**
 * An ordered list of blocks, each of one of the field's sets. Blocks are added from a searchable
 * picker at the end or between two blocks, dragged by their grip, duplicated, switched off (kept
 * but not shown in the apps) and deleted after confirming. A block with an error opens itself.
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
    const { errors, options } = useContentEditor();
    const rows = rowsOf(value);
    const sets = field.sets ?? [];
    const groups = field.groups ?? [];
    const serverMeta = (meta?.rows ?? {}) as Record<string, RowMeta | undefined>;
    const [copiedMeta, setCopiedMeta] = useState<Record<string, RowMeta>>({});
    const rowMeta = (row: ReplicatorRow) => serverMeta[row.id] ?? copiedMeta[row.id];
    const [open, setOpen] = useState<Record<string, boolean>>({});
    const maxSets = typeof field.config.max_sets === 'number' ? field.config.max_sets : undefined;
    const minSets = typeof field.config.min_sets === 'number' ? field.config.min_sets : undefined;
    const canAdd = !disabled && sets.length > 0 && (maxSets === undefined || rows.length < maxSets);

    const setOf = (row: ReplicatorRow) => sets.find((set) => set.handle === row.type);
    const groupOf = (set: Modules.Content.Data.SetData | undefined) => groups.find((group) => group.handle === set?.group);
    const isOpen = (row: ReplicatorRow, index: number) => (open[row.id] ?? false) || errorCount(errors, `${path}.${index}`) > 0;

    const insert = (index: number, row: ReplicatorRow) => {
        setOpen((current) => ({ ...current, [row.id]: true }));
        onChange([...rows.slice(0, index), row, ...rows.slice(index)]);
    };

    const add = (index: number, set: Modules.Content.Data.SetData) =>
        insert(index, { ...(structuredClone(set.defaults) as Record<string, unknown>), id: newRowId(set.handle), type: set.handle, enabled: true });

    const update = (index: number, changes: Record<string, unknown>) => {
        onChange(rows.map((row, position) => (position === index ? { ...row, ...changes } : row)));
    };

    const move = (index: number, offset: number) => {
        const reordered = [...rows];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(index + offset, 0, moved);
        onChange(reordered);
    };

    const setAll = (next: boolean) => setOpen(Object.fromEntries(rows.map((row) => [row.id, next])));

    /** The control that adds a block at the index: the single set directly, else the picker. */
    const addControl = (index: number, trigger: ReactNode) =>
        sets.length === 1 ? (
            <Slot onClick={() => add(index, sets[0])}>{trigger}</Slot>
        ) : (
            <SetPicker
                sets={sets}
                groups={groups}
                onPick={(set) => add(index, set)}
            >
                {trigger}
            </SetPicker>
        );

    return (
        <div className="grid min-w-0 grid-cols-1 gap-2">
            {field.instructions && <p className="text-muted-foreground -mt-1 text-xs">{field.instructions}</p>}

            {rows.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="text-muted-foreground text-xs">
                        {rows.length === 1 ? '1 Block' : `${rows.length} Blöcke`}
                        {maxSets !== undefined && ` von höchstens ${maxSets}`}
                        {minSets !== undefined && rows.length < minSets && ` · mindestens ${minSets} nötig`}
                    </span>
                    <span className="flex gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-7 px-2 text-xs"
                            onClick={() => setAll(true)}
                        >
                            <ChevronsUpDown className="size-3.5" />
                            Alle aufklappen
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-7 px-2 text-xs"
                            onClick={() => setAll(false)}
                        >
                            <ChevronsDownUp className="size-3.5" />
                            Alle zuklappen
                        </Button>
                    </span>
                </div>
            )}

            {rows.length === 0 && (
                <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-center text-sm">
                    Noch keine Blöcke.{minSets !== undefined && ` Mindestens ${minSets} nötig.`}
                </p>
            )}

            <div className="grid grid-cols-1">
                <SortableList
                    items={rows}
                    idOf={(row) => row.id}
                    labelOf={(row) => setOf(row)?.display ?? row.type}
                    onReorder={onChange}
                    disabled={disabled}
                >
                    {(row, index, sortable) => {
                        const set = setOf(row);
                        const rowPath = `${path}.${index}`;

                        return (
                            <div {...sortable.containerProps}>
                                {index > 0 &&
                                    (canAdd ? (
                                        <InsertPoint>
                                            {addControl(
                                                index,
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="bg-background size-6 rounded-full"
                                                    aria-label="Block hier einfügen"
                                                >
                                                    <Plus className="size-3.5" />
                                                </Button>,
                                            )}
                                        </InsertPoint>
                                    ) : (
                                        <div className="h-4" />
                                    ))}
                                <BlockCard
                                    row={row}
                                    index={index}
                                    count={rows.length}
                                    set={set}
                                    group={groupOf(set)}
                                    open={isOpen(row, index)}
                                    onOpenChange={(next) => setOpen((current) => ({ ...current, [row.id]: next }))}
                                    errors={errorCount(errors, rowPath)}
                                    preview={rowPreview(row, set, rowMeta(row), options)}
                                    disabled={disabled}
                                    sortable={sortable}
                                    onChange={(changes) => update(index, changes)}
                                    onDuplicate={() => {
                                        const copied = duplicate(row, set, rowMeta(row));
                                        setCopiedMeta((current) => ({ ...current, [copied.row.id]: copied.meta }));
                                        insert(index + 1, copied.row);
                                    }}
                                    onMove={(offset) => move(index, offset)}
                                    onRemove={() => onChange(rows.filter((_, position) => position !== index))}
                                >
                                    {set ? (
                                        <Fields
                                            fields={set.fields}
                                            values={row}
                                            onChange={(handle, fieldValue) => update(index, { [handle]: fieldValue })}
                                            pathPrefix={rowPath}
                                            meta={rowMeta(row)}
                                            disabled={disabled}
                                        />
                                    ) : (
                                        <p className="text-muted-foreground text-sm">Diesen Blocktyp gibt es nicht mehr. Lösche den Block.</p>
                                    )}
                                </BlockCard>
                            </div>
                        );
                    }}
                </SortableList>
            </div>

            <div>
                {canAdd ? (
                    addControl(
                        rows.length,
                        <Button
                            type="button"
                            variant="outline"
                        >
                            <Plus className="size-4" />
                            Block hinzufügen
                        </Button>,
                    )
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        disabled
                    >
                        <Plus className="size-4" />
                        Block hinzufügen
                    </Button>
                )}
            </div>
        </div>
    );
}
