import { contentRequest, type PickerItem, useContentEditor } from '@/components/content/editor-context';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ArrowDown, ArrowUp, LoaderCircle, Search, X } from 'lucide-react';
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

/** A search box for posts that offers matches to pick. */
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
        <div className="relative max-w-xl">
            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
            <Input
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                onFocus={() => setOpen(true)}
                onBlur={() => window.setTimeout(() => setOpen(false), 150)}
                placeholder="Beitrag suchen"
                className="pl-8"
                role="combobox"
                aria-expanded={open}
                disabled={disabled}
            />
            {open && (
                <div
                    role="listbox"
                    className="bg-popover text-popover-foreground absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-md border p-1 shadow-md"
                >
                    {searching && offered.length === 0 && <LoaderCircle className="text-muted-foreground mx-auto my-3 size-4 animate-spin" />}
                    {!searching && offered.length === 0 && <p className="text-muted-foreground px-2 py-3 text-sm">Keine Beiträge gefunden.</p>}
                    {offered.map((post) => (
                        <button
                            key={post.id}
                            type="button"
                            role="option"
                            aria-selected={false}
                            className="hover:bg-accent hover:text-accent-foreground flex w-full items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-left text-sm"
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={() => {
                                onPick(post);
                                setTerm('');
                            }}
                        >
                            <span className="truncate">{post.title}</span>
                            {post.published === false && <Badge variant="secondary">Entwurf</Badge>}
                        </button>
                    ))}
                </div>
            )}
        </div>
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
                <ol className="divide-y rounded-md border">
                    {ids.map((id, index) => (
                        <li
                            key={id}
                            className="flex items-center gap-2 px-3 py-1.5"
                        >
                            <span className="min-w-0 flex-1 truncate text-sm">{title(id)}</span>
                            {known[id]?.published === false && <Badge variant="secondary">Entwurf</Badge>}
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
                                disabled={disabled || index === ids.length - 1}
                                onClick={() => move(index, 1)}
                            >
                                <ArrowDown className="size-4" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Entfernen"
                                disabled={disabled}
                                onClick={() => store(ids.filter((other) => other !== id))}
                            >
                                <X className="size-4" />
                            </Button>
                        </li>
                    ))}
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
