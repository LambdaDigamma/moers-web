import { BlueprintSections } from '@/components/content/blueprint-sections';
import { ContentEditorContext, contentRequest, type PickerItem } from '@/components/content/editor-context';
import { Field } from '@/components/content/field';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useInitials } from '@/hooks/use-initials';
import { dayDifference, formatDate } from '@/lib/date-format';
import { cn } from '@/lib/utils';
import { CircleAlert, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface HistoryItem {
    id: number;
    action: 'revision' | 'publish' | 'unpublish';
    message: string | null;
    author: string | null;
    createdAt: string | null;
}

const actionLabels: Record<HistoryItem['action'], string> = {
    revision: 'Gesichert',
    publish: 'Veröffentlicht',
    unpublish: 'Zurückgezogen',
};

const actionVariants: Record<HistoryItem['action'], 'default' | 'secondary' | 'outline'> = {
    revision: 'secondary',
    publish: 'default',
    unpublish: 'outline',
};

function dayLabel(createdAt: string | null): string {
    if (!createdAt) {
        return 'Ohne Datum';
    }

    const difference = dayDifference(createdAt);

    if (difference === 0) {
        return 'Heute';
    }

    if (difference === -1) {
        return 'Gestern';
    }

    return formatDate(createdAt, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) ?? '';
}

/** The items grouped by the day they were made, newest first, as they come. */
function byDay(history: HistoryItem[]): { day: string; items: HistoryItem[] }[] {
    const groups: { day: string; items: HistoryItem[] }[] = [];

    for (const item of history) {
        const day = dayLabel(item.createdAt);
        const last = groups[groups.length - 1];

        if (last?.day === day) {
            last.items.push(item);
        } else {
            groups.push({ day, items: [item] });
        }
    }

    return groups;
}

interface RevisionHistoryProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    history: HistoryItem[];
    organisation: string;
    pageId: string;
    /** The site the history belongs to; undefined for the origin. */
    site: string | undefined;
    editorSite: string;
    options: Record<string, PickerItem[]>;
    canRestore: boolean;
    /** Whether the site is live: then a restored version waits in the working copy. */
    published: boolean;
    /** Whether restoring would also drop changes that are not saved yet. */
    dirty: boolean;
    processing: boolean;
    onRestore: (revision: number) => void;
}

/**
 * The saved, published and withdrawn versions of one site of a page on a timeline by day. A
 * version opens read-only in a second panel, from where it can be restored after confirming.
 */
export function RevisionHistory({
    open,
    onOpenChange,
    history,
    organisation,
    pageId,
    site,
    editorSite,
    options,
    canRestore,
    published,
    dirty,
    processing,
    onRestore,
}: RevisionHistoryProps) {
    const getInitials = useInitials();
    const [previewed, setPreviewed] = useState<HistoryItem | null>(null);

    return (
        <>
            <Sheet
                open={open}
                onOpenChange={onOpenChange}
            >
                <SheetContent className="w-full gap-0 sm:max-w-md">
                    <SheetHeader className="border-b">
                        <SheetTitle>Verlauf</SheetTitle>
                        <SheetDescription>Gesicherte, veröffentlichte und zurückgezogene Fassungen dieser Sprache.</SheetDescription>
                    </SheetHeader>
                    <div className="flex-1 overflow-y-auto p-4">
                        {history.length === 0 && <p className="text-muted-foreground text-sm">Noch keine Fassungen.</p>}
                        <div className="grid gap-6">
                            {byDay(history).map((group) => (
                                <section
                                    key={group.day}
                                    className="grid gap-2"
                                >
                                    <h3 className="text-muted-foreground text-xs font-medium">{group.day}</h3>
                                    <ol className="border-border ml-3.5 grid gap-1 border-l">
                                        {group.items.map((item) => (
                                            <li
                                                key={item.id}
                                                className="-ml-3.5"
                                            >
                                                <button
                                                    type="button"
                                                    className={cn(
                                                        'hover:bg-accent flex w-full items-start gap-3 rounded-md p-2 text-left',
                                                        previewed?.id === item.id && 'bg-accent',
                                                    )}
                                                    onClick={() => setPreviewed(item)}
                                                >
                                                    <Avatar className="ring-background size-7 ring-4">
                                                        <AvatarFallback className="text-xs">
                                                            {item.author ? getInitials(item.author) : '?'}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                                        <span className="flex flex-wrap items-center gap-2">
                                                            <Badge variant={actionVariants[item.action]}>{actionLabels[item.action]}</Badge>
                                                            {item.createdAt && (
                                                                <time
                                                                    className="text-muted-foreground text-xs"
                                                                    dateTime={item.createdAt}
                                                                >
                                                                    {formatDate(item.createdAt, { timeStyle: 'short' })}
                                                                </time>
                                                            )}
                                                        </span>
                                                        {item.message && <span className="text-sm">{item.message}</span>}
                                                        {item.author && <span className="text-muted-foreground text-xs">{item.author}</span>}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ol>
                                </section>
                            ))}
                        </div>
                    </div>
                </SheetContent>
            </Sheet>

            <RevisionPreview
                item={previewed}
                onClose={() => setPreviewed(null)}
                url={previewed ? route('organisations.pages.revisions.show', { organisation, page: pageId, revision: previewed.id, site }) : null}
                editorSite={editorSite}
                organisation={organisation}
                options={options}
                canRestore={canRestore}
                published={published}
                dirty={dirty}
                processing={processing}
                onRestore={(revision) => {
                    setPreviewed(null);
                    onRestore(revision);
                }}
            />
        </>
    );
}

/** One version of the page, loaded when it is opened and shown with every field read-only. */
function RevisionPreview({
    item,
    onClose,
    url,
    organisation,
    editorSite,
    options,
    canRestore,
    published,
    dirty,
    processing,
    onRestore,
}: {
    item: HistoryItem | null;
    onClose: () => void;
    url: string | null;
    organisation: string;
    editorSite: string;
    options: Record<string, PickerItem[]>;
    canRestore: boolean;
    published: boolean;
    dirty: boolean;
    processing: boolean;
    onRestore: (revision: number) => void;
}) {
    const [entry, setEntry] = useState<Modules.Content.Data.EntryEditorData | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (!url) {
            return;
        }

        let cancelled = false;
        setEntry(null);
        setError(null);
        contentRequest<{ data: Modules.Content.Data.EntryEditorData }>(url)
            .then((response) => !cancelled && setEntry(response.data))
            .catch((reason: Error) => !cancelled && setError(reason.message));

        return () => {
            cancelled = true;
        };
    }, [url]);

    return (
        <Sheet
            open={item !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent className="w-full gap-0 sm:max-w-2xl">
                <SheetHeader className="border-b">
                    <SheetTitle>
                        {item ? actionLabels[item.action] : 'Fassung'}
                        {item?.createdAt && ` · ${formatDate(item.createdAt, { dateStyle: 'medium', timeStyle: 'short' })}`}
                    </SheetTitle>
                    <SheetDescription>{item?.message ?? 'So sah diese Sprache der Seite in dieser Fassung aus.'}</SheetDescription>
                </SheetHeader>
                <div className="bg-muted/40 flex-1 overflow-y-auto p-4">
                    {error && (
                        <Alert variant="destructive">
                            <CircleAlert className="size-4" />
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    )}
                    {!entry && !error && (
                        <div className="grid gap-3">
                            <Skeleton className="h-8 w-2/3" />
                            <Skeleton className="h-32 w-full" />
                            <Skeleton className="h-32 w-full" />
                        </div>
                    )}
                    {entry && (
                        <ContentEditorContext.Provider value={{ organisation, site: editorSite, options, errors: {}, disabled: true }}>
                            <div className="grid gap-6">
                                {entry.blueprint.tabs.map((tab) => (
                                    <BlueprintSections
                                        key={tab.handle}
                                        sections={tab.sections}
                                        values={entry.values}
                                        renderField={(field) => (
                                            <Field
                                                field={field}
                                                value={entry.values[field.handle]}
                                                onChange={() => undefined}
                                                path={field.handle}
                                                meta={entry.meta[field.handle]?.meta}
                                                disabled
                                            />
                                        )}
                                    />
                                ))}
                            </div>
                        </ContentEditorContext.Provider>
                    )}
                </div>
                {canRestore && item && (
                    <SheetFooter className="border-t sm:flex-row sm:justify-end">
                        <AlertDialog>
                            <AlertDialogTrigger asChild>
                                <Button disabled={processing || !entry}>
                                    <RotateCcw className="size-4" />
                                    Wiederherstellen
                                </Button>
                            </AlertDialogTrigger>
                            <AlertDialogContent>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>Diese Fassung wiederherstellen?</AlertDialogTitle>
                                    <AlertDialogDescription>
                                        {published
                                            ? 'Deine Arbeitskopie wird durch diese Fassung ersetzt. Die Apps zeigen sie erst, wenn du veröffentlichst.'
                                            : 'Die Seite wird durch diese Fassung ersetzt.'}
                                        {dirty && ' Deine ungespeicherten Änderungen gehen verloren.'}
                                    </AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                    <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                    <AlertDialogAction
                                        type="button"
                                        onClick={() => onRestore(item.id)}
                                    >
                                        Wiederherstellen
                                    </AlertDialogAction>
                                </AlertDialogFooter>
                            </AlertDialogContent>
                        </AlertDialog>
                    </SheetFooter>
                )}
            </SheetContent>
        </Sheet>
    );
}
