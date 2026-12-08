import { newRowId, type ReplicatorRow, useContentEditor } from '@/components/content/editor-context';
import { Fields } from '@/components/content/field';
import { rowPreview } from '@/components/content/previews';
import { SetIcon, SetPicker } from '@/components/content/set-picker';
import { DragHandle, type SortableItemProps, SortableList } from '@/components/content/sortable-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { confirm } from '@inertiaui/modal-react';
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
    Maximize2,
    Minimize2,
    MoreHorizontal,
    Plus,
    Trash2,
} from 'lucide-react';
import { type KeyboardEvent, type ReactNode, type Ref, useEffect, useRef, useState } from 'react';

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

const FOCUSABLE =
    'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [contenteditable="true"], [tabindex]:not([tabindex="-1"])';

/** An icon button among a field's actions at the end of its label row, as Statamic's quick actions. */
function FieldAction({
    ref,
    label,
    disabled = false,
    onClick,
    children,
}: {
    ref?: Ref<HTMLButtonElement>;
    label: string;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    ref={ref}
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="text-muted-foreground hover:text-foreground size-7"
                    aria-label={label}
                    disabled={disabled}
                    onClick={onClick}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

/** The dashed line that links the blocks, as in Statamic, from the left edge of the cards. */
function Connector({ className }: { className?: string }) {
    return <div className={cn('border-muted-foreground/40 absolute inset-y-0 left-3.5 border-l border-dashed', className)} />;
}

/**
 * The gap between two blocks, linked by the connector. On hover or focus it shows a bar with a
 * round button that inserts a block there.
 */
function InsertPoint({ children }: { children?: ReactNode }) {
    return (
        <div className="group/insert relative flex h-6 items-center justify-center">
            <Connector className={cn(children && 'transition-opacity group-focus-within/insert:opacity-0 group-hover/insert:opacity-0')} />
            {children && (
                <>
                    <div className="via-muted-foreground/20 absolute inset-x-0 top-1/2 h-1.5 -translate-y-1/2 rounded-full bg-linear-to-r from-transparent to-transparent opacity-0 transition-opacity group-focus-within/insert:opacity-100 group-hover/insert:opacity-100" />
                    <div className="relative opacity-0 transition-opacity group-focus-within/insert:opacity-100 group-hover/insert:opacity-100">
                        {children}
                    </div>
                </>
            )}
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
    const name = set?.display ?? row.type;

    const remove = async () => {
        if (
            await confirm({
                title: 'Block löschen?',
                description: `„${preview.text || name}“ verschwindet von der Seite, sobald du speicherst. Zum Ausblenden reicht der Schalter „Sichtbar in der App“.`,
                confirmText: 'Löschen',
                cancelText: 'Abbrechen',
                variant: 'destructive',
            })
        ) {
            onRemove();
        }
    };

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
            data-replicator-set
            className={cn(
                'bg-card relative w-full rounded-lg border shadow-xs',
                errors > 0 && 'border-destructive',
                !row.enabled && 'border-dashed',
                sortable.isDragging && 'shadow-lg',
            )}
        >
            <div
                className={cn(
                    'group/header bg-muted/50 hover:bg-muted flex items-center gap-1 rounded-[calc(var(--radius-lg)-1px)] px-1.5 transition-colors',
                    open && 'bg-muted rounded-b-none',
                )}
                onKeyDown={keyDown}
            >
                <DragHandle
                    {...sortable.handleProps}
                    label={`${name} verschieben`}
                    disabled={disabled}
                />
                <button
                    type="button"
                    className="focus-visible:ring-ring/50 flex min-w-0 flex-1 cursor-pointer items-center gap-4 rounded-md py-2 pr-4 pl-1 text-left outline-none focus-visible:ring-[3px]"
                    aria-expanded={open}
                    aria-label={`${name}${open ? ' zuklappen' : ' aufklappen'}`}
                    onClick={() => onOpenChange(!open)}
                >
                    <span
                        className={cn(
                            'bg-background inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full border px-3 text-sm font-medium shadow-xs',
                            !row.enabled && 'opacity-60',
                        )}
                    >
                        <SetIcon
                            name={set?.icon ?? group?.icon}
                            className="text-muted-foreground size-3.5"
                        />
                        {group && (
                            <>
                                <span className="text-muted-foreground">{group.display}</span>
                                <ChevronRight className="text-muted-foreground size-3" />
                            </>
                        )}
                        {name}
                    </span>
                    {open && set?.instructions && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span
                                    className="text-muted-foreground -ml-2 hidden sm:inline-flex"
                                    aria-label={set.instructions}
                                >
                                    <Info className="size-3.5" />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>{set.instructions}</TooltipContent>
                        </Tooltip>
                    )}
                    {!open && (preview.images.length > 0 || preview.text !== '') && (
                        <span className={cn('flex min-w-0 items-center gap-2', !row.enabled && 'opacity-60')}>
                            {preview.images.map((image) => (
                                <img
                                    key={image.url}
                                    src={image.url}
                                    alt={image.alt}
                                    className="size-6 shrink-0 rounded object-cover"
                                />
                            ))}
                            {preview.text !== '' && <span className="text-muted-foreground truncate text-sm">{preview.text}</span>}
                        </span>
                    )}
                </button>
                {errors > 0 && (
                    <Badge
                        variant="destructive"
                        className="mr-1 shrink-0"
                    >
                        <CircleAlert />
                        {errors === 1 ? '1 Fehler' : `${errors} Fehler`}
                    </Badge>
                )}
                <Tooltip>
                    <TooltipTrigger asChild>
                        <span className="flex shrink-0 items-center px-1">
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
                            className="text-muted-foreground size-7"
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
                            onSelect={remove}
                        >
                            <Trash2 />
                            Löschen
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <CollapsibleContent className="border-t p-4">{children}</CollapsibleContent>
        </Collapsible>
    );
}

/**
 * An ordered list of blocks, each of one of the field's sets. Blocks are added from a searchable
 * picker at the end or between two blocks, dragged by their grip, duplicated, switched off (kept
 * but not shown in the apps) and deleted after confirming. A block with an error opens itself.
 */
export function ReplicatorField({
    header,
    field,
    value,
    onChange,
    path,
    meta,
    disabled = false,
}: {
    /** The field's label row, drawn with the field's actions at its end. */
    header: ReactNode;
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

    /** The blocks fill the window, as in Statamic; the page behind does not scroll and Esc leaves. */
    const [fullscreen, setFullscreen] = useState(false);
    const fullscreenRef = useRef<HTMLDivElement>(null);
    const fullscreenToggleRef = useRef<HTMLButtonElement>(null);

    const toggleFullscreen = (next: boolean) => {
        setFullscreen(next);
        window.requestAnimationFrame(() => fullscreenToggleRef.current?.focus());
    };

    useEffect(() => {
        if (!fullscreen) {
            return;
        }

        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        /**
         * Tab stays in the blocks and the unsaved-changes bar. Menus and dialogs opened from
         * them keep their own focus handling.
         */
        const keyDown = (event: globalThis.KeyboardEvent) => {
            const container = fullscreenRef.current;
            const fromEditor = event.target instanceof HTMLElement && event.target.isContentEditable && Boolean(container?.contains(event.target));

            if (event.key === 'Escape' && (!event.defaultPrevented || fromEditor)) {
                toggleFullscreen(false);

                return;
            }

            if (event.defaultPrevented) {
                return;
            }

            const active = document.activeElement;

            if (
                event.key !== 'Tab' ||
                !container ||
                (active?.closest('[role="dialog"], [role="menu"], [role="listbox"]') ?? container) !== container
            ) {
                return;
            }

            const focusable = [container, ...document.querySelectorAll<HTMLElement>('[data-focus-trap-include]')]
                .flatMap((root) => [...root.querySelectorAll<HTMLElement>(FOCUSABLE)])
                .filter((element) => element.getClientRects().length > 0 && !element.closest('[inert]'));
            const position = active instanceof HTMLElement ? focusable.indexOf(active) : -1;
            const last = focusable.length - 1;

            event.preventDefault();
            focusable[position === -1 ? (event.shiftKey ? last : 0) : (position + (event.shiftKey ? last : 1)) % focusable.length]?.focus();
        };

        window.addEventListener('keydown', keyDown);

        return () => {
            document.body.style.overflow = overflow;
            window.removeEventListener('keydown', keyDown);
        };
    }, [fullscreen]);

    const allOpen = rows.every((row, index) => isOpen(row, index));
    const allClosed = rows.every((row, index) => !isOpen(row, index));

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
        <div
            ref={fullscreenRef}
            className={fullscreen ? 'bg-background fixed inset-0 z-30 overflow-y-auto' : 'grid min-w-0 grid-cols-1 gap-2'}
            role={fullscreen ? 'dialog' : undefined}
            aria-modal={fullscreen || undefined}
            aria-label={fullscreen ? field.display : undefined}
        >
            <div className={cn('flex items-center gap-2', fullscreen && 'bg-background sticky top-0 z-10 border-b px-4 py-3 sm:px-6')}>
                <div className="min-w-0 flex-1">{header}</div>
                {rows.length > 0 && (
                    <span className="text-muted-foreground text-xs tabular-nums">
                        {rows.length === 1 ? '1 Block' : `${rows.length} Blöcke`}
                        {maxSets !== undefined && ` von ${maxSets}`}
                        {minSets !== undefined && rows.length < minSets && ` · mindestens ${minSets} nötig`}
                    </span>
                )}
                <div className="-my-1 flex items-center">
                    <FieldAction
                        label="Alle aufklappen"
                        disabled={rows.length === 0 || allOpen}
                        onClick={() => setAll(true)}
                    >
                        <ChevronsUpDown className="size-4" />
                    </FieldAction>
                    <FieldAction
                        label="Alle zuklappen"
                        disabled={rows.length === 0 || allClosed}
                        onClick={() => setAll(false)}
                    >
                        <ChevronsDownUp className="size-4" />
                    </FieldAction>
                    <FieldAction
                        ref={fullscreenToggleRef}
                        label={fullscreen ? 'Vollbild verlassen' : 'Vollbild'}
                        onClick={() => toggleFullscreen(!fullscreen)}
                    >
                        {fullscreen ? <Minimize2 className="size-4" /> : <Maximize2 className="size-4" />}
                    </FieldAction>
                </div>
            </div>
            <div className={cn('contents', fullscreen && 'mx-auto grid max-w-5xl grid-cols-1 gap-2 px-4 py-6 pb-28 sm:px-6')}>
                {field.instructions && <p className="text-muted-foreground -mt-1 text-xs">{field.instructions}</p>}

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
                                                        className="bg-background size-7 rounded-full shadow-sm"
                                                        aria-label="Block hier einfügen"
                                                    >
                                                        <Plus className="size-4" />
                                                    </Button>,
                                                )}
                                            </InsertPoint>
                                        ) : (
                                            <InsertPoint />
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

                <div className={cn('relative', rows.length > 0 && '-mt-2 pt-6')}>
                    {rows.length > 0 && <Connector className="bottom-4" />}
                    {canAdd ? (
                        addControl(
                            rows.length,
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="relative"
                            >
                                <Plus className="size-4" />
                                Block hinzufügen
                            </Button>,
                        )
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="relative"
                            disabled
                        >
                            <Plus className="size-4" />
                            Block hinzufügen
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}
