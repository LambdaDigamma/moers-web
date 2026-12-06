import { ContentEditorContext, isFieldVisible, type PickerItem } from '@/components/content/editor-context';
import { Field } from '@/components/content/field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/date-format';
import { cn } from '@/lib/utils';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { type FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, History, LoaderCircle, RefreshCw, RotateCcw, Save, Send, Trash2, Undo2 } from 'lucide-react';
import { useState } from 'react';

interface HistoryItem {
    id: number;
    action: 'revision' | 'publish' | 'unpublish';
    message: string | null;
    author: string | null;
    createdAt: string | null;
}

interface EditPageProps {
    entry: Modules.Content.Data.EntryEditorData;
    history: HistoryItem[];
    options: Record<string, PickerItem[]>;
    screens: string[];
}

const SLUG = 'slug';

const historyLabels: Record<HistoryItem['action'], string> = {
    revision: 'Gesichert',
    publish: 'Veröffentlicht',
    unpublish: 'Zurückgezogen',
};

function statusOf(entry: Modules.Content.Data.EntryEditorData): { label: string; variant: 'default' | 'outline' | 'secondary' } {
    if (!entry.published) {
        return { label: 'Entwurf', variant: 'secondary' };
    }

    return entry.hasWorkingCopy ? { label: 'Unveröffentlichte Änderungen', variant: 'outline' } : { label: 'Veröffentlicht', variant: 'default' };
}

/** A dialog that asks for an optional note before an action such as publishing. */
function MessageDialog({
    open,
    onOpenChange,
    title,
    description,
    confirm,
    processing,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    confirm: string;
    processing: boolean;
    onConfirm: (message: string) => void;
}) {
    const [message, setMessage] = useState('');

    return (
        <Dialog
            open={open}
            onOpenChange={onOpenChange}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="revision-message">Notiz (optional)</Label>
                    <Textarea
                        id="revision-message"
                        value={message}
                        maxLength={500}
                        onChange={(event) => setMessage(event.target.value)}
                        placeholder="Was hat sich geändert?"
                    />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Abbrechen
                    </Button>
                    <Button
                        type="button"
                        disabled={processing}
                        onClick={() => onConfirm(message)}
                    >
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {confirm}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * The editor of one site of a page. It holds what was typed until a save succeeds; the page is
 * mounted anew for every new version the server sends, so a failed save keeps the input.
 */
function PageEditor({ entry, history, options, screens }: EditPageProps) {
    const page = usePage<OrganisationAccessSharedData & { errors: Record<string, string> }>();
    const { organisationAccess: access, errors } = page.props;
    const organisation = access.organisation.slug;
    const pageId = entry.originId ?? entry.id;
    const isLocalization = entry.originId !== null;
    const originSite = entry.sites.find((site) => site.isOrigin);
    const originOffline = isLocalization && !originSite?.published;
    const publishedLocalizations = isLocalization ? [] : entry.sites.filter((site) => !site.isOrigin && site.published);
    const [values, setValues] = useState<Record<string, unknown>>(entry.values);
    const [overridden, setOverridden] = useState<string[]>(entry.overriddenFields);
    const [processing, setProcessing] = useState(false);
    const [dialog, setDialog] = useState<'publish' | 'revision' | null>(null);
    const status = statusOf(entry);
    const { abilities } = entry;
    const fields = entry.blueprint.tabs.flatMap((tab) => tab.sections.flatMap((section) => section.fields));

    const isInherited = (handle: string) =>
        isLocalization && entry.meta[handle]?.inherited !== false && !overridden.includes(handle) && handle !== SLUG;
    const isLocalizable = (handle: string) => fields.find((field) => field.handle === handle)?.localizable ?? false;

    const change = (handle: string, value: unknown) => {
        setValues((current) => ({ ...current, [handle]: value }));

        if (isLocalization && handle !== SLUG && !overridden.includes(handle)) {
            setOverridden((current) => [...current, handle]);
        }
    };

    const inheritAgain = (handle: string) => {
        setOverridden((current) => current.filter((other) => other !== handle));
        setValues((current) => ({ ...current, [handle]: entry.originValues?.[handle] ?? null }));
    };

    const payloadValues = (): Record<string, FormDataConvertible> => {
        if (!isLocalization) {
            return values as Record<string, FormDataConvertible>;
        }

        return Object.fromEntries(
            Object.entries(values).filter(([handle]) => handle === SLUG || (overridden.includes(handle) && isLocalizable(handle))),
        ) as Record<string, FormDataConvertible>;
    };

    const site = isLocalization ? entry.site : undefined;
    const visitOptions = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    const save = () => {
        router.put(
            route('organisations.pages.update', { organisation, page: pageId }),
            { version: entry.version, site, values: payloadValues() },
            visitOptions,
        );
    };

    const action = (name: 'publish' | 'unpublish' | 'discard' | 'revisions.store', message?: string) => {
        router.post(
            route(`organisations.pages.${name}`, { organisation, page: pageId }),
            { version: entry.version, site, message: message || null },
            {
                ...visitOptions,
                onSuccess: () => setDialog(null),
            },
        );
    };

    /** Saves what was typed, then publishes it with the version the save produced. */
    const saveAndPublish = (message: string) => {
        if (!abilities.save) {
            action('publish', message);

            return;
        }

        router.put(
            route('organisations.pages.update', { organisation, page: pageId }),
            { version: entry.version, site, values: payloadValues() },
            {
                ...visitOptions,
                onSuccess: (saved) => {
                    const version = (saved.props as unknown as EditPageProps).entry.version;
                    router.post(
                        route('organisations.pages.publish', { organisation, page: pageId }),
                        { version, site, message: message || null },
                        { preserveScroll: true },
                    );
                },
            },
        );
    };

    const restore = (revision: number) => {
        router.post(route('organisations.pages.restore', { organisation, page: pageId, revision }), { version: entry.version, site }, visitOptions);
    };

    const destroy = () => {
        router.delete(route('organisations.pages.destroy', { organisation, page: pageId }), { data: { version: entry.version }, ...visitOptions });
    };

    const fieldErrors = Object.fromEntries(
        Object.entries(errors).filter(([key]) => !['stale_entry', 'page', 'version', 'message', 'values'].includes(key)),
    );
    const generalError = errors.page ?? errors.version ?? errors.message ?? errors.values;
    const title = typeof values.title === 'string' && values.title !== '' ? values.title : 'Seite';

    return (
        <ContentEditorContext.Provider
            value={{ organisation, site: entry.site, options, errors: fieldErrors, disabled: !abilities.save || processing }}
        >
            <Head title={`${title} · Seiten · ${access.organisation.name}`} />

            <div className="flex flex-col gap-4">
                <Link
                    href={route('organisations.pages.index', { organisation })}
                    className="text-muted-foreground hover:text-foreground flex w-fit items-center gap-1 text-sm"
                >
                    <ArrowLeft className="size-4" />
                    Alle Seiten
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="grid gap-2">
                        <h2 className="text-xl font-semibold tracking-tight">{title}</h2>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant={status.variant}>{status.label}</Badge>
                            {screens.length > 0 && <span className="text-muted-foreground text-sm">Verwendet für: {screens.join(', ')}</span>}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {entry.hasWorkingCopy && abilities.save && (
                            <AlertDialog>
                                <AlertDialogTrigger asChild>
                                    <Button
                                        variant="ghost"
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
                                            onClick={() => action('discard')}
                                        >
                                            Verwerfen
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        )}
                        {entry.published && abilities.publish && publishedLocalizations.length === 0 && (
                            <Button
                                variant="outline"
                                disabled={processing}
                                onClick={() => action('unpublish')}
                            >
                                Zurückziehen
                            </Button>
                        )}
                        {entry.published && abilities.publish && publishedLocalizations.length > 0 && (
                            <AlertDialog>
                                <AlertDialogTrigger asChild>
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Zurückziehen
                                    </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>Seite in allen Sprachen zurückziehen?</AlertDialogTitle>
                                        <AlertDialogDescription>
                                            Die Seite verschwindet aus den Apps, auch in {publishedLocalizations.map((site) => site.name).join(', ')}.
                                            Jede Sprache musst du danach einzeln wieder veröffentlichen.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                        <AlertDialogAction
                                            type="button"
                                            onClick={() => action('unpublish')}
                                        >
                                            Zurückziehen
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        )}
                        <Button
                            variant="outline"
                            disabled={!abilities.save || processing}
                            onClick={save}
                        >
                            {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            Speichern
                        </Button>
                        <Button
                            disabled={!abilities.publish || originOffline || processing}
                            onClick={() => setDialog('publish')}
                        >
                            <Send className="size-4" />
                            Veröffentlichen
                        </Button>
                    </div>
                </div>

                <div className="flex w-fit flex-wrap gap-1 rounded-lg border p-1">
                    {entry.sites.map((other) => (
                        <Link
                            key={other.handle}
                            href={route('organisations.pages.edit', { organisation, page: pageId, site: other.isOrigin ? undefined : other.handle })}
                            className={cn(
                                'rounded-md px-3 py-1 text-sm',
                                other.handle === entry.site
                                    ? 'bg-accent text-accent-foreground font-medium'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            preserveScroll
                        >
                            {other.name}
                            {!other.published && <span className="text-muted-foreground ml-1 text-xs">(Entwurf)</span>}
                        </Link>
                    ))}
                </div>
                {entry.published && abilities.publish && entry.hasWorkingCopy && (
                    <p className="text-muted-foreground text-sm">Gespeicherte Änderungen erscheinen in den Apps erst nach dem Veröffentlichen.</p>
                )}
                {originOffline && abilities.publish && (
                    <p className="text-muted-foreground text-sm">
                        Veröffentliche zuerst die Seite in {originSite?.name ?? 'Deutsch'}. Solange sie offline ist, ist es diese Sprache auch.
                    </p>
                )}
                {isLocalization && (
                    <p className="text-muted-foreground text-sm">
                        Felder ohne eigene Fassung kommen aus der Seite in {originSite?.name ?? 'Deutsch'}. Sobald du eines änderst, hat diese Sprache
                        ihre eigene Fassung.
                    </p>
                )}
            </div>

            {errors.stale_entry && (
                <Alert variant="destructive">
                    <CircleAlert className="size-4" />
                    <AlertTitle>{errors.stale_entry}</AlertTitle>
                    <AlertDescription>
                        <p>Deine Eingaben sind noch da. Kopiere, was du behalten willst, und lade die Seite neu.</p>
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-2"
                            onClick={() => router.reload()}
                        >
                            <RefreshCw className="size-4" />
                            Neu laden
                        </Button>
                    </AlertDescription>
                </Alert>
            )}
            {generalError && (
                <Alert variant="destructive">
                    <CircleAlert className="size-4" />
                    <AlertDescription>{generalError}</AlertDescription>
                </Alert>
            )}
            {Object.keys(fieldErrors).length > 0 && (
                <Alert variant="destructive">
                    <CircleAlert className="size-4" />
                    <AlertDescription>Die Seite enthält Fehler. Sie sind bei den Feldern markiert.</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="flex min-w-0 flex-col gap-6">
                    {entry.blueprint.tabs.map((tab) => (
                        <Card key={tab.handle}>
                            <CardHeader>
                                <CardTitle>{tab.display}</CardTitle>
                                {tab.instructions && <CardDescription>{tab.instructions}</CardDescription>}
                            </CardHeader>
                            <CardContent className="grid gap-6">
                                {tab.sections.map((section, index) => (
                                    <div
                                        key={index}
                                        className="grid gap-5"
                                    >
                                        {section.display && <h3 className="font-medium">{section.display}</h3>}
                                        {section.fields
                                            .filter((field) => isFieldVisible(field, values))
                                            .map((field) => {
                                                const inherited = isInherited(field.handle);
                                                const readOnly = entry.meta[field.handle]?.readOnly ?? false;

                                                return (
                                                    <div
                                                        key={field.handle}
                                                        className="grid gap-2"
                                                    >
                                                        <div className={cn(inherited && 'opacity-80')}>
                                                            <Field
                                                                field={field}
                                                                value={values[field.handle]}
                                                                onChange={(value) => change(field.handle, value)}
                                                                path={field.handle}
                                                                meta={entry.meta[field.handle]?.meta}
                                                                disabled={!abilities.save || processing || readOnly}
                                                                labelAddon={
                                                                    isLocalization &&
                                                                    field.localizable &&
                                                                    field.handle !== SLUG &&
                                                                    (inherited ? (
                                                                        <Badge variant="secondary">
                                                                            von {originSite?.name ?? 'Deutsch'} übernommen
                                                                        </Badge>
                                                                    ) : (
                                                                        <>
                                                                            <Badge variant="outline">überschrieben</Badge>
                                                                            <Button
                                                                                type="button"
                                                                                variant="link"
                                                                                size="sm"
                                                                                className="h-auto p-0 text-xs"
                                                                                disabled={!abilities.save}
                                                                                onClick={() => inheritAgain(field.handle)}
                                                                            >
                                                                                <RotateCcw className="size-3" />
                                                                                {originSite?.name ?? 'Deutsch'} wieder übernehmen
                                                                            </Button>
                                                                        </>
                                                                    ))
                                                                }
                                                            />
                                                        </div>
                                                        {readOnly && (
                                                            <p className="text-muted-foreground text-xs">
                                                                Gilt für alle Sprachen und wird in {originSite?.name ?? 'Deutsch'} bearbeitet.
                                                            </p>
                                                        )}
                                                    </div>
                                                );
                                            })}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <History className="size-4" />
                                Verlauf
                            </CardTitle>
                            <CardDescription>Gesicherte und veröffentlichte Fassungen dieser Sprache.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!abilities.save || processing}
                                onClick={() => setDialog('revision')}
                            >
                                Fassung sichern
                            </Button>
                            {history.length === 0 && <p className="text-muted-foreground text-sm">Noch keine Fassungen.</p>}
                            <ol className="grid gap-3">
                                {history.map((item) => (
                                    <li
                                        key={item.id}
                                        className="grid gap-1 border-l-2 pl-3"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-sm font-medium">{historyLabels[item.action]}</span>
                                            {abilities.publish && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-7 px-2 text-xs"
                                                    disabled={processing}
                                                    onClick={() => restore(item.id)}
                                                >
                                                    Wiederherstellen
                                                </Button>
                                            )}
                                        </div>
                                        <span className="text-muted-foreground text-xs">
                                            {item.createdAt && (
                                                <time dateTime={item.createdAt}>
                                                    {formatDate(item.createdAt, { dateStyle: 'medium', timeStyle: 'short' })}
                                                </time>
                                            )}
                                            {item.author && ` · ${item.author}`}
                                        </span>
                                        {item.message && <p className="text-sm">{item.message}</p>}
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>

                    {abilities.delete && !isLocalization && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Seite löschen</CardTitle>
                                <CardDescription>Geht nur, solange kein Bildschirm der Apps und keine andere Seite auf sie verweist.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <AlertDialog>
                                    <AlertDialogTrigger asChild>
                                        <Button
                                            variant="outline"
                                            className="text-destructive"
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
                                                onClick={destroy}
                                            >
                                                Löschen
                                            </AlertDialogAction>
                                        </AlertDialogFooter>
                                    </AlertDialogContent>
                                </AlertDialog>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>

            <MessageDialog
                open={dialog === 'publish'}
                onOpenChange={(open) => setDialog(open ? 'publish' : null)}
                title="Veröffentlichen"
                description="Speichert deine Eingaben und zeigt diese Sprache der Seite in den Apps."
                confirm="Veröffentlichen"
                processing={processing}
                onConfirm={saveAndPublish}
            />
            <MessageDialog
                open={dialog === 'revision'}
                onOpenChange={(open) => setDialog(open ? 'revision' : null)}
                title="Fassung sichern"
                description="Hält den gespeicherten Stand im Verlauf fest, ohne ihn zu veröffentlichen."
                confirm="Sichern"
                processing={processing}
                onConfirm={(message) => action('revisions.store', message)}
            />
        </ContentEditorContext.Provider>
    );
}

export default function EditPage(props: EditPageProps) {
    return (
        <OrganisationTabPage>
            <PageEditor
                key={`${props.entry.id}-${props.entry.version}`}
                {...props}
            />
        </OrganisationTabPage>
    );
}
