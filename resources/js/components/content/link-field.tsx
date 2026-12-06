import { type PickerItem, useContentEditor } from '@/components/content/editor-context';
import { PostSearch } from '@/components/content/entries-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { X } from 'lucide-react';
import { useState } from 'react';

type LinkKind = 'url' | 'entry' | 'post';

const TARGET = /^(entry|post)::(.+)$/;

function kindOf(value: unknown): LinkKind {
    const match = typeof value === 'string' ? TARGET.exec(value) : null;

    return match ? (match[1] as LinkKind) : 'url';
}

/** A link to an address (http(s), mailto:, tel:), a page or a post of the organisation. */
export function LinkField({
    field,
    value,
    onChange,
    meta,
    disabled = false,
}: {
    field: Modules.Content.Data.FieldData;
    value: unknown;
    onChange: (value: string | null) => void;
    meta?: Record<string, unknown>;
    disabled?: boolean;
}) {
    const { options } = useContentEditor();
    const [kind, setKind] = useState<LinkKind>(kindOf(value));
    const [picked, setPicked] = useState<PickerItem | null>((meta?.item as PickerItem | null | undefined) ?? null);
    const current = typeof value === 'string' ? value : '';
    const targetId = TARGET.exec(current)?.[2] ?? null;
    const pages = ((field.config.collections ?? ['pages']) as string[]).flatMap((resource) => options[resource] ?? []);

    const switchTo = (next: string) => {
        if (next === '' || next === kind) {
            return;
        }

        setKind(next as LinkKind);
        setPicked(null);
        onChange(null);
    };

    return (
        <div className="grid gap-3">
            <ToggleGroup
                type="single"
                variant="outline"
                value={kind}
                onValueChange={switchTo}
                disabled={disabled}
                className="justify-start"
            >
                <ToggleGroupItem value="url">Adresse</ToggleGroupItem>
                <ToggleGroupItem value="entry">Seite</ToggleGroupItem>
                <ToggleGroupItem value="post">Beitrag</ToggleGroupItem>
            </ToggleGroup>

            {kind === 'url' && (
                <Input
                    type="url"
                    value={current}
                    onChange={(event) => onChange(event.target.value === '' ? null : event.target.value)}
                    placeholder="https://"
                    className="max-w-xl"
                    disabled={disabled}
                />
            )}

            {kind === 'entry' && (
                <Select
                    value={kind === kindOf(current) && targetId ? targetId : undefined}
                    onValueChange={(id) => onChange(`entry::${id}`)}
                    disabled={disabled}
                >
                    <SelectTrigger className="max-w-sm">
                        <SelectValue placeholder="Seite wählen" />
                    </SelectTrigger>
                    <SelectContent>
                        {pages.map((page) => (
                            <SelectItem
                                key={page.id}
                                value={page.id}
                            >
                                {page.title}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}

            {kind === 'post' &&
                (targetId && kindOf(current) === 'post' ? (
                    <div className="flex max-w-xl items-center gap-2 rounded-md border px-3 py-1.5">
                        <span className="min-w-0 flex-1 truncate text-sm">{picked?.title ?? `Beitrag #${targetId}`}</span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Beitrag entfernen"
                            disabled={disabled}
                            onClick={() => {
                                setPicked(null);
                                onChange(null);
                            }}
                        >
                            <X className="size-4" />
                        </Button>
                    </div>
                ) : (
                    <PostSearch
                        disabled={disabled}
                        onPick={(post) => {
                            setPicked(post);
                            onChange(`post::${post.id}`);
                        }}
                    />
                ))}
        </div>
    );
}
