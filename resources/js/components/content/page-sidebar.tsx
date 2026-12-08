import { EditorSection } from '@/components/content/blueprint-sections';
import { pageStatusLabels, pageStatusOf, StatusDot } from '@/components/content/page-status';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { History } from 'lucide-react';

/** The sites of the page, each with its status; the one being edited is marked. */
export function SitesCard({ entry, organisation, pageId }: { entry: Modules.Content.Data.EntryEditorData; organisation: string; pageId: string }) {
    return (
        <EditorSection
            title="Sprachen"
            compact
        >
            <nav
                aria-label="Sprachen"
                className="-m-2 grid gap-0.5"
            >
                {entry.sites.map((site) => {
                    const current = site.handle === entry.site;
                    const status = pageStatusOf(site.published, site.hasWorkingCopy);

                    return (
                        <Link
                            key={site.handle}
                            href={route('organisations.pages.edit', { organisation, page: pageId, site: site.isOrigin ? undefined : site.handle })}
                            className={cn(
                                'flex items-center gap-2 rounded-md px-2 py-1.5 text-sm',
                                current ? 'bg-accent text-accent-foreground font-medium' : 'hover:bg-accent/60',
                            )}
                            aria-current={current ? 'page' : undefined}
                            preserveScroll
                        >
                            <StatusDot status={status} />
                            <span className="flex-1">{site.name}</span>
                            {site.isOrigin && <Badge variant="outline">Original</Badge>}
                            <span className="sr-only">{pageStatusLabels[status]}</span>
                        </Link>
                    );
                })}
            </nav>
        </EditorSection>
    );
}

/** Where the edited site stands between the live page, the saved working copy and what is typed. */
export function RevisionsCard({
    entry,
    dirty,
    onShowHistory,
}: {
    entry: Modules.Content.Data.EntryEditorData;
    dirty: boolean;
    onShowHistory: () => void;
}) {
    const status = pageStatusOf(entry.published, entry.hasWorkingCopy);
    const lines = [
        entry.published ? 'Diese Sprache ist in den Apps zu sehen.' : 'Diese Sprache ist nicht in den Apps zu sehen.',
        entry.published && entry.hasWorkingCopy && 'Gespeicherte Änderungen warten auf das Veröffentlichen.',
        dirty && 'Es gibt ungespeicherte Änderungen.',
    ].filter((line): line is string => typeof line === 'string');

    return (
        <EditorSection
            title="Status"
            compact
            actions={
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="text-muted-foreground -my-1 -mr-2 h-7 px-2"
                    onClick={onShowHistory}
                >
                    <History className="size-3.5" />
                    Verlauf
                </Button>
            }
        >
            <div className="grid gap-2">
                <p className="flex items-center gap-2 text-sm font-medium">
                    <StatusDot status={status} />
                    {pageStatusLabels[status]}
                </p>
                <div className="text-muted-foreground grid gap-1 text-sm">
                    {lines.map((line) => (
                        <span key={line}>{line}</span>
                    ))}
                </div>
            </div>
        </EditorSection>
    );
}
