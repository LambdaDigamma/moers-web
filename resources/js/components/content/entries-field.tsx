import { contentRequest, type PickerItem, useContentEditor } from '@/components/content/editor-context';
import { DragHandle, SortableList } from '@/components/content/sortable-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { ArrowDown, ArrowUp, LoaderCircle, MoreHorizontal, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';

const NONE = '__none__';

function idsOf(value: unknown): string[] {
    if (typeof value === 'string' && value !== '') {
        return [value];
    }

    return Array.isArray(value) ? value.filter((id): id is string => typeof id === 'string') : [];
}

/** Posts of the organisation's feeds whose title contains the term, from the server. */
export function usePostSearch(term: string): { results: PickerItem[]; searching: boolean } {
    const { organisation, site } = useContentEditor();
    const [results, setResults] = useState<PickerItem[]>([]);
    const [searching, setSearching] = useState(false);

    useEffect(() => {
        let cancelled = false;
        const timeout = window.setTimeout(() => {
            setSearching(true);
            contentRequest<{ data: PickerItem[] }>(route('organisations.pages.posts.search', { organisation, q: term, site }))
                .then((response) => !cancelled && setResults(response.data))
                .catch(() => !cancelled && setResults([]))
                .finally(() => !cancelled && setSearching(false));
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timeout);
        };
    }, [organisation, site, term]);

    return { results, searching };
}

/**
 * A button that opens a search for posts: the server finds the matches, arrows and Enter pick
 * one, unpublished posts are marked.
 */
export function PostSearch({
    onPick,
    exclude = [],
    disabled = false,
}: {
    onPick: (post: PickerItem) => void;
    exclude?: string[];
    disabled?: boolean;
}) {
    const [term, setTerm] = useState('');
    const [open, setOpen] = useState(false);
    const { results, searching } = usePostSearch(open ? term : '');
    const offered = results.filter((post) => !exclude.includes(post.id));

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setTerm('');
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-expanded={open}
                    className="text-muted-foreground w-full max-w-xl justify-start font-normal"
                    disabled={disabled}
                >
                    <Search className="size-4" />
                    Beitrag suchen …
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                className="w-(--radix-popover-trigger-width) min-w-72 p-0"
            >
                <Command shouldFilter={false}>
                    <CommandInput
                        value={term}
                        onValueChange={setTerm}
                        placeholder="Titel eingeben"
                    />
                    <CommandList className="max-h-72">
                        {searching && offered.length === 0 ? (
                            <div className="flex justify-center py-4">
                                <LoaderCircle className="text-muted-foreground size-4 animate-spin" />
                            </div>
                        ) : (
                            <CommandEmpty>Keine Beiträge gefunden.</CommandEmpty>
                        )}
                        {offered.map((post) => (
                            <CommandItem
                                key={post.id}
                                value={post.id}
                                onSelect={() => {
                                    onPick(post);
                                    setOpen(false);
                                    setTerm('');
                                }}
                                className="justify-between gap-2"
                            >
                                <span className="truncate">{post.title}</span>
                                {post.published === false && <Badge variant="secondary">Entwurf</Badge>}
                            </CommandItem>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}

/**
 * Picked items of the field's resources: checkboxes for feeds, a select for a single page, a
 * search for posts. Stores a list of ids, or one id with `max_items: 1`.
 */
export function EntriesField({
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
    const { options } = useContentEditor();
    const resources = (field.config.collections ?? []) as string[];
    const single = field.config.max_items === 1;
    const maxItems = typeof field.config.max_items === 'number' ? field.config.max_items : Infinity;
    const ids = idsOf(value);
    const listed = resources.every((resource) => options[resource] !== undefined);
    const available = resources.flatMap((resource) => (options[resource] ?? []).map((item) => ({ ...item, resource })));
    const [known, setKnown] = useState<Record<string, PickerItem>>(() =>
        Object.fromEntries([...((meta?.items ?? []) as PickerItem[]), ...available].map((item) => [item.id, item])),
    );

    const store = (next: string[]) => onChange(single ? (next[0] ?? null) : next);
    const title = (id: string) => known[id]?.title ?? available.find((item) => item.id === id)?.title ?? `#${id}`;

    if (listed && single) {
        return (
            <Select
                value={ids[0] ?? NONE}
                onValueChange={(next) => store(next === NONE ? [] : [next])}
                disabled={disabled}
            >
                <SelectTrigger className="max-w-sm">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={NONE}>Keine</SelectItem>
                    {available.map((item) => (
                        <SelectItem
                            key={item.id}
                            value={item.id}
                        >
                            {item.title}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    if (listed) {
        return (
            <div className="grid gap-2 sm:grid-cols-2">
                {available.length === 0 && <p className="text-muted-foreground text-sm">Hier gibt es noch nichts zur Auswahl.</p>}
                {available.map((item) => (
                    <label
                        key={item.id}
                        className="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            checked={ids.includes(item.id)}
                            disabled={disabled || (!ids.includes(item.id) && ids.length >= maxItems)}
                            onCheckedChange={(checked) => store(checked === true ? [...ids, item.id] : ids.filter((id) => id !== item.id))}
                        />
                        {item.title}
                    </label>
                ))}
            </div>
        );
    }

    const move = (index: number, offset: number) => {
        const reordered = [...ids];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(index + offset, 0, moved);
        store(reordered);
    };

    return (
        <div className="grid gap-3">
            {ids.length > 0 && (
                <ol className="grid grid-cols-1 gap-1.5">
                    <SortableList
                        items={ids}
                        idOf={(id) => id}
                        labelOf={title}
                        onReorder={store}
                        disabled={disabled}
                    >
                        {(id, index, sortable) => (
                            <li
                                {...sortable.containerProps}
                                className={cn('bg-card flex items-center gap-2 rounded-md border py-1 pr-1 pl-2', sortable.isDragging && 'shadow-lg')}
                            >
                                <DragHandle
                                    {...sortable.handleProps}
                                    label={`${title(id)} verschieben`}
                                    disabled={disabled}
                                />
                                <span className="text-muted-foreground w-5 shrink-0 text-right text-xs tabular-nums">{index + 1}.</span>
                                <span className="min-w-0 flex-1 truncate text-sm">{title(id)}</span>
                                {known[id]?.published === false && <Badge variant="secondary">Entwurf</Badge>}
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={`Aktionen für ${title(id)}`}
                                            disabled={disabled}
                                        >
                                            <MoreHorizontal className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            disabled={index === 0}
                                            onSelect={() => move(index, -1)}
                                        >
                                            <ArrowUp />
                                            Früher
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            disabled={index === ids.length - 1}
                                            onSelect={() => move(index, 1)}
                                        >
                                            <ArrowDown />
                                            Später
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => store(ids.filter((other) => other !== id))}
                                        >
                                            <X />
                                            Entfernen
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </li>
                        )}
                    </SortableList>
                </ol>
            )}
            {ids.length < maxItems && (
                <PostSearch
                    exclude={ids}
                    disabled={disabled}
                    onPick={(post) => {
                        setKnown((current) => ({ ...current, [post.id]: post }));
                        store(single ? [post.id] : [...ids, post.id]);
                    }}
                />
            )}
        </div>
    );
}
