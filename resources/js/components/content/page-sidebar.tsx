import { pageStatusLabels, pageStatusOf, StatusDot } from '@/components/content/page-status';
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
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { History, Save, Trash2, Undo2 } from 'lucide-react';

/** The sites of the page, each with its status; the one being edited is marked. */
export function SitesCard({ entry, organisation, pageId }: { entry: Modules.Content.Data.EntryEditorData; organisation: string; pageId: string }) {
    return (
        <Card className="gap-3 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm">Bearbeiten in</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-1 px-2">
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
            </CardContent>
        </Card>
    );
}

/**
 * Where the edited site stands between the live page, the saved working copy and what is typed,
 * with the history and the actions on the working copy.
 */
export function RevisionsCard({
    entry,
    dirty,
    processing,
    onShowHistory,
    onCreateRevision,
    onDiscard,
}: {
    entry: Modules.Content.Data.EntryEditorData;
    dirty: boolean;
    processing: boolean;
    onShowHistory: () => void;
    onCreateRevision: () => void;
    onDiscard: () => void;
}) {
    const { abilities } = entry;
    const lines = [
        entry.published ? 'Diese Sprache ist veröffentlicht.' : 'Diese Sprache ist nicht veröffentlicht.',
        entry.published && entry.hasWorkingCopy && 'Gespeicherte Änderungen warten auf das Veröffentlichen.',
        dirty && 'Es gibt ungespeicherte Änderungen.',
    ].filter((line): line is string => typeof line === 'string');

    return (
        <Card className="gap-3 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm">Fassungen</CardTitle>
                <CardDescription className="grid gap-1">
                    {lines.map((line) => (
                        <span key={line}>{line}</span>
                    ))}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-2 px-4">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onShowHistory}
                >
                    <History className="size-4" />
                    Verlauf anzeigen
                </Button>
                {abilities.save && (
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={processing}
                        onClick={onCreateRevision}
                    >
                        <Save className="size-4" />
                        Fassung sichern
                    </Button>
                )}
                {entry.hasWorkingCopy && abilities.save && (
                    <AlertDialog>
                        <AlertDialogTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={processing}
                            >
                                <Undo2 className="size-4" />
                                Änderungen verwerfen
                            </Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                            <AlertDialogHeader>
                                <AlertDialogTitle>Änderungen verwerfen?</AlertDialogTitle>
                                <AlertDialogDescription>
                                    Die gespeicherten, unveröffentlichten Änderungen gehen verloren. Die veröffentlichte Seite bleibt.
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                                <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                <AlertDialogAction
                                    type="button"
                                    onClick={onDiscard}
                                >
                                    Verwerfen
                                </AlertDialogAction>
                            </AlertDialogFooter>
                        </AlertDialogContent>
                    </AlertDialog>
                )}
            </CardContent>
        </Card>
    );
}

export function DeletePageCard({ title, processing, onDelete }: { title: string; processing: boolean; onDelete: () => void }) {
    return (
        <Card className="gap-3 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm">Seite löschen</CardTitle>
                <CardDescription>Geht nur, solange kein Bildschirm der Apps und keine andere Seite auf sie verweist.</CardDescription>
            </CardHeader>
            <CardContent className="px-4">
                <AlertDialog>
                    <AlertDialogTrigger asChild>
                        <Button
                            variant="outline"
                            size="sm"
                            className="text-destructive w-full"
                            disabled={processing}
                        >
                            <Trash2 className="size-4" />
                            Löschen
                        </Button>
                    </AlertDialogTrigger>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>„{title}“ löschen?</AlertDialogTitle>
                            <AlertDialogDescription>
                                Die Seite verschwindet in allen Sprachen aus den Apps und aus dieser Liste.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                            <AlertDialogAction
                                type="button"
                                className="bg-destructive hover:bg-destructive/90 text-white"
                                onClick={onDelete}
                            >
                                Löschen
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </CardContent>
        </Card>
    );
}
