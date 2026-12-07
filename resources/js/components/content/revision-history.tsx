import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/hooks/use-initials';
import { dayDifference, formatDate } from '@/lib/date-format';
import { Modal, ModalLink } from '@inertiaui/modal-react';

export interface HistoryItem {
    id: number;
    action: 'revision' | 'publish' | 'unpublish';
    message: string | null;
    author: string | null;
    createdAt: string | null;
}

export const actionLabels: Record<HistoryItem['action'], string> = {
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

/** A local timeline with server-backed previews stacked above it, without visiting away from the draft. */
export function RevisionHistory({
    history,
    organisation,
    pageId,
    site,
}: {
    history: HistoryItem[];
    organisation: string;
    pageId: string;
    site: string | undefined;
}) {
    const getInitials = useInitials();

    return (
        <Modal
            name="page-history"
            slideover
            maxWidth="md"
            title="Verlauf"
            description="Gesicherte, veröffentlichte und zurückgezogene Fassungen dieser Sprache."
        >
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
                                    <ModalLink
                                        href={route('organisations.pages.revisions.show', { organisation, page: pageId, revision: item.id, site })}
                                        className="hover:bg-accent flex w-full items-start gap-3 rounded-md p-2 text-left"
                                    >
                                        <Avatar className="ring-background size-7 ring-4">
                                            <AvatarFallback className="text-xs">{item.author ? getInitials(item.author) : '?'}</AvatarFallback>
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
                                    </ModalLink>
                                </li>
                            ))}
                        </ol>
                    </section>
                ))}
            </div>
        </Modal>
    );
}
