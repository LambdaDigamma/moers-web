import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Blocks, Image, type LucideIcon, Newspaper, Rss, Type } from 'lucide-react';
import { type ReactNode, useState } from 'react';

/** The icons a blueprint may name for a set or a group of sets. */
const icons: Record<string, LucideIcon> = {
    rss: Rss,
    newspaper: Newspaper,
    text: Type,
    image: Image,
};

export function SetIcon({ name, className }: { name: string | null | undefined; className?: string }) {
    const Icon = (name && icons[name]) || Blocks;

    return <Icon className={className} />;
}

/**
 * Whether a set's handle, name, instructions or group contain every word of the search. Letters
 * scattered across a long instruction text don't count, so the first result is the one meant.
 */
function matches(value: string, search: string, keywords?: string[]): number {
    const text = [value, ...(keywords ?? [])].join(' ').toLocaleLowerCase('de');

    return search
        .toLocaleLowerCase('de')
        .split(/\s+/)
        .every((word) => text.includes(word))
        ? 1
        : 0;
}

/**
 * A searchable list of the sets a replicator can add, grouped like the blueprint groups them. The
 * search matches names, handles and instructions; arrows and Enter pick a set.
 */
export function SetPicker({
    sets,
    groups,
    onPick,
    children,
    align = 'start',
}: {
    sets: Modules.Content.Data.SetData[];
    groups: Modules.Content.Data.SetGroupData[];
    onPick: (set: Modules.Content.Data.SetData) => void;
    /** The button that opens the picker. */
    children: ReactNode;
    align?: 'start' | 'center' | 'end';
}) {
    const [open, setOpen] = useState(false);
    const ungrouped = sets.filter((set) => !groups.some((group) => group.handle === set.group));
    const sections = [
        ...groups.map((group) => ({ key: group.handle, heading: group.display, sets: sets.filter((set) => set.group === group.handle) })),
        ...(ungrouped.length > 0 ? [{ key: '', heading: undefined, sets: ungrouped }] : []),
    ].filter((section) => section.sets.length > 0);

    return (
        <Popover
            open={open}
            onOpenChange={setOpen}
        >
            <PopoverTrigger asChild>{children}</PopoverTrigger>
            <PopoverContent
                align={align}
                className="w-80 p-0"
            >
                <Command filter={matches}>
                    <CommandInput placeholder="Block suchen …" />
                    <CommandList className="max-h-80">
                        <CommandEmpty>Kein passender Block.</CommandEmpty>
                        {sections.map((section) => (
                            <CommandGroup
                                key={section.key}
                                heading={section.heading}
                            >
                                {section.sets.map((set) => (
                                    <CommandItem
                                        key={set.handle}
                                        value={set.handle}
                                        keywords={[set.display, set.instructions ?? '', section.heading ?? '']}
                                        onSelect={() => {
                                            setOpen(false);
                                            onPick(set);
                                        }}
                                        className="items-start gap-3 py-2"
                                    >
                                        <span className="bg-muted mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md">
                                            <SetIcon
                                                name={set.icon}
                                                className="size-4"
                                            />
                                        </span>
                                        <span className="grid gap-0.5">
                                            <span className="font-medium">{set.display}</span>
                                            {set.instructions && <span className="text-muted-foreground text-xs">{set.instructions}</span>}
                                        </span>
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
