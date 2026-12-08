import { BlueprintSections } from '@/components/content/blueprint-sections';
import { ContentEditorContext, hasErrorsBelow, type PickerItem } from '@/components/content/editor-context';
import { Field } from '@/components/content/field';
import { RevisionsCard, SitesCard } from '@/components/content/page-sidebar';
import { pageStatusLabels, pageStatusOf, StatusDot } from '@/components/content/page-status';
import { PendingChangesBar } from '@/components/content/pending-changes-bar';
import { actionLabels, type PublishAction, PublishPanel } from '@/components/content/publish-panel';
import { type HistoryItem, RevisionHistory } from '@/components/content/revision-history';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useDirtyGuard } from '@/hooks/use-dirty-guard';
import { useElementWidth } from '@/hooks/use-element-width';
import { useSaveShortcut } from '@/hooks/use-save-shortcut';
import { cn } from '@/lib/utils';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { type FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { confirm, visitModal } from '@inertiaui/modal-react';
import {
    ArrowLeft,
    ChevronDown,
    CircleAlert,
    Ellipsis,
    EyeOff,
    History,
    Link2,
    LoaderCircle,
    Lock,
    RefreshCw,
    Save,
    Send,
    Trash2,
    Undo2,
    Unlink2,
} from 'lucide-react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

interface EditPageProps {
    entry: Modules.Content.Data.EntryEditorData;
    history: HistoryItem[];
    options: Record<string, PickerItem[]>;
    screens: string[];
}

const SLUG = 'slug';

/** The blueprint tab whose fields go into the sidebar, next to the page's own cards. */
const SIDEBAR_TAB = 'sidebar';

/** Below this width of the editor the sidebar becomes the last tab. */
const SIDEBAR_MIN_WIDTH = 920;

/** Tabs as a row of labels over a line, the active one underlined, as in Statamic's publish form. */
const UNDERLINE_TABS = 'h-auto w-full justify-start gap-6 rounded-none border-b bg-transparent p-0';
const UNDERLINE_TAB =
    'text-muted-foreground hover:text-foreground data-[state=active]:border-foreground data-[state=active]:text-foreground -mb-px h-auto flex-none rounded-none border-0 border-b-2 border-transparent px-0.5 pt-1 pb-2.5 data-[state=active]:bg-transparent data-[state=active]:shadow-none dark:data-[state=active]:bg-transparent';

const GENERAL_ERRORS = ['stale_entry', 'page', 'version', 'message', 'values'];

function tabFromHash(handles: string[]): string | undefined {
    const hash = decodeURIComponent(window.location.hash.slice(1));

    return handles.includes(hash) ? hash : undefined;
}

/**
 * Whether the typed values differ from the server's for the field: compared as JSON, since the
 * values are what the editor sends.
 */
function differs(left: unknown, right: unknown): boolean {
    return JSON.stringify(left ?? null) !== JSON.stringify(right ?? null);
}

/**
 * The link between a translation's field and the original: inherited (editing it makes it the
 * translation's own), own (it can follow the original again, after confirming) or shared by
 * every site and edited in the original.
 */
function SyncControl({
    state,
    originName,
    disabled,
    onDesync,
    onSync,
}: {
    state: 'inherited' | 'own' | 'shared';
    originName: string;
    disabled: boolean;
    onDesync: () => void;
    onSync: () => void;
}): ReactNode {
    if (state === 'shared') {
        return (
            <Tooltip>
                <TooltipTrigger asChild>
                    <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                        <Lock className="size-3" />
                        Gemeinsam
                    </span>
                </TooltipTrigger>
                <TooltipContent>Gilt für alle Sprachen und wird in {originName} bearbeitet.</TooltipContent>
            </Tooltip>
        );
    }

    if (state === 'inherited') {
        return (
            <Tooltip>
                <TooltipTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="text-muted-foreground size-6"
                        aria-label={`Von ${originName} übernommen. Eigene Fassung anlegen`}
                        disabled={disabled}
                        onClick={onDesync}
                    >
                        <Link2 className="size-3.5" />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>Von {originName} übernommen. Ändere das Feld oder klicke, um eine eigene Fassung anzulegen.</TooltipContent>
            </Tooltip>
        );
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-6 text-amber-600 dark:text-amber-500"
                    aria-label={`Eigene Fassung. Wieder ${originName} übernehmen`}
                    disabled={disabled}
                    onClick={async () => {
                        if (
                            await confirm({
                                title: `Wieder ${originName} übernehmen?`,
                                description: `Die eigene Fassung dieses Felds geht verloren. Es zeigt dann wieder, was in ${originName} steht, auch nach späteren Änderungen dort.`,
                                confirmText: 'Übernehmen',
                                cancelText: 'Abbrechen',
                                variant: 'destructive',
                            })
                        ) {
                            onSync();
                        }
                    }}
                >
                    <Unlink2 className="size-3.5" />
                </Button>
            </TooltipTrigger>
            <TooltipContent>Eigene Fassung. Klicke, um wieder {originName} zu übernehmen.</TooltipContent>
        </Tooltip>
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
    const originName = originSite?.name ?? 'Deutsch';
    const originOffline = isLocalization && !originSite?.published;
    const publishedLocalizations = isLocalization ? [] : entry.sites.filter((site) => !site.isOrigin && site.published);
    const { abilities } = entry;
    const [values, setValues] = useState<Record<string, unknown>>(entry.values);
    const [overridden, setOverridden] = useState<string[]>(entry.overriddenFields);
    const [processing, setProcessing] = useState(false);
    const [panelOpen, setPanelOpen] = useState(false);
    const [panelAction, setPanelAction] = useState<PublishAction>('publish');
    const editorRef = useRef<HTMLDivElement>(null);
    const editorWidth = useElementWidth(editorRef);
    const narrow = editorWidth > 0 && editorWidth < SIDEBAR_MIN_WIDTH;

    const fields = useMemo(() => entry.blueprint.tabs.flatMap((tab) => tab.sections.flatMap((section) => section.fields)), [entry.blueprint]);
    const mainTabs = entry.blueprint.tabs.filter((tab) => tab.handle !== SIDEBAR_TAB);
    const sidebarTab = entry.blueprint.tabs.find((tab) => tab.handle === SIDEBAR_TAB);
    const tabHandles = [...mainTabs.map((tab) => tab.handle), ...(narrow ? [SIDEBAR_TAB] : [])];
    const [activeTab, setActiveTab] = useState<string>(() => tabFromHash(tabHandles) ?? mainTabs[0]?.handle ?? SIDEBAR_TAB);
    const shownTab = tabHandles.includes(activeTab) ? activeTab : tabHandles[0];

    const changedFields = fields.filter(
        (field) =>
            differs(values[field.handle], entry.values[field.handle]) ||
            overridden.includes(field.handle) !== entry.overriddenFields.includes(field.handle),
    );
    const dirty = changedFields.length > 0;
    const { allowNextVisit } = useDirtyGuard(dirty);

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
        if (!abilities.save || processing) {
            return;
        }

        router.put(
            route('organisations.pages.update', { organisation, page: pageId }),
            { version: entry.version, site, values: payloadValues() },
            visitOptions,
        );
    };

    useSaveShortcut(save, abilities.save);

    const post = (name: 'publish' | 'unpublish' | 'discard' | 'revisions.store', version: number, message?: string) => {
        router.post(
            route(`organisations.pages.${name}`, { organisation, page: pageId }),
            { version, site, message: message || null },
            { ...visitOptions, onSuccess: () => setPanelOpen(false) },
        );
    };

    /** Publishes or keeps a version; open changes are saved first, with the version that produces. */
    const submitPanel = (action: PublishAction, message: string) => {
        const name = action === 'revision' ? 'revisions.store' : action;

        if (action === 'unpublish' || !dirty || !abilities.save) {
            post(name, entry.version, message);

            return;
        }

        router.put(
            route('organisations.pages.update', { organisation, page: pageId }),
            { version: entry.version, site, values: payloadValues() },
            {
                ...visitOptions,
                onSuccess: (saved) => post(name, (saved.props as unknown as EditPageProps).entry.version, message),
            },
        );
    };

    const openPanel = (action: PublishAction) => {
        setPanelAction(action);
        setPanelOpen(true);
    };

    /** Back to what the server sent, without asking: the bar that offers it shows what is lost. */
    const reset = () => {
        setValues(entry.values);
        setOverridden(entry.overriddenFields);
    };

    const discard = async () => {
        if (
            await confirm({
                title: 'Änderungen verwerfen?',
                description: 'Die gespeicherten, unveröffentlichten Änderungen gehen verloren. Die veröffentlichte Seite bleibt.',
                confirmText: 'Verwerfen',
                cancelText: 'Abbrechen',
                variant: 'destructive',
            })
        ) {
            post('discard', entry.version);
        }
    };

    const destroy = async () => {
        if (
            await confirm({
                title: `„${title}“ löschen?`,
                description:
                    'Die Seite verschwindet in allen Sprachen aus den Apps und aus dieser Liste. Das geht nur, solange kein Bildschirm der Apps und keine andere Seite auf sie verweist.',
                confirmText: 'Löschen',
                cancelText: 'Abbrechen',
                variant: 'destructive',
            })
        ) {
            router.delete(route('organisations.pages.destroy', { organisation, page: pageId }), {
                data: { version: entry.version },
                ...visitOptions,
            });
        }
    };

    const fieldErrors = useMemo(() => Object.fromEntries(Object.entries(errors).filter(([key]) => !GENERAL_ERRORS.includes(key))), [errors]);
    const generalError = errors.page ?? errors.version ?? errors.message ?? errors.values;
    const title = typeof values.title === 'string' && values.title !== '' ? values.title : 'Seite';
    const status = pageStatusOf(entry.published, entry.hasWorkingCopy);

    const tabOfField = (handle: string): string =>
        entry.blueprint.tabs.find((tab) => tab.sections.some((section) => section.fields.some((field) => field.handle === handle)))?.handle ??
        SIDEBAR_TAB;
    const tabHasErrors = (tab: Modules.Content.Data.TabData) =>
        tab.sections.some((section) => section.fields.some((field) => hasErrorsBelow(fieldErrors, field.handle)));

    /** After a failed save: the tab of the first field with an error, then that error itself. */
    useEffect(() => {
        const firstField = fields.find((field) => hasErrorsBelow(fieldErrors, field.handle));

        if (!firstField) {
            return;
        }

        const tab = tabOfField(firstField.handle);

        if (tab !== SIDEBAR_TAB || narrow) {
            setActiveTab(tab);
        }

        const firstPath = Object.keys(fieldErrors).find((key) => key === firstField.handle || key.startsWith(`${firstField.handle}.`));
        const frame = window.requestAnimationFrame(() =>
            window.requestAnimationFrame(() => {
                const container = editorRef.current;
                const target =
                    (firstPath ? container?.querySelector<HTMLElement>(`[data-field-path="${CSS.escape(firstPath)}"]`) : null) ??
                    container?.querySelector<HTMLElement>('[data-field-error]');

                target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                target?.querySelector<HTMLElement>('input, textarea, [contenteditable="true"], button')?.focus({ preventScroll: true });
            }),
        );

        return () => window.cancelAnimationFrame(frame);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [fieldErrors]);

    const chooseTab = (handle: string) => {
        setActiveTab(handle);
        window.history.replaceState(window.history.state, '', `#${encodeURIComponent(handle)}`);
    };

    const renderField = (field: Modules.Content.Data.FieldData) => {
        const readOnly = entry.meta[field.handle]?.readOnly ?? false;
        const inherited = isInherited(field.handle);
        const syncState = readOnly ? 'shared' : inherited ? 'inherited' : 'own';
        const showsSync = isLocalization && field.handle !== SLUG && (readOnly || field.localizable);

        return (
            <div className={cn(inherited && 'opacity-80')}>
                <Field
                    field={field}
                    value={values[field.handle]}
                    onChange={(value) => change(field.handle, value)}
                    path={field.handle}
                    meta={entry.meta[field.handle]?.meta}
                    disabled={!abilities.save || processing || readOnly}
                    labelAddon={
                        showsSync && (
                            <SyncControl
                                state={syncState}
                                originName={originName}
                                disabled={!abilities.save}
                                onDesync={() => setOverridden((current) => [...current, field.handle])}
                                onSync={() => inheritAgain(field.handle)}
                            />
                        )
                    }
                />
            </div>
        );
    };

    const publishActions: PublishAction[] = [
        ...(abilities.publish && !originOffline ? (['publish'] as const) : []),
        ...(abilities.publish && entry.published ? (['unpublish'] as const) : []),
        ...(abilities.save ? (['revision'] as const) : []),
    ];

    const showHistory = () => void visitModal('#page-history');
    const canDiscard = entry.hasWorkingCopy && abilities.save;
    const canDelete = abilities.delete && !isLocalization;
    const primaryAction = publishActions.includes('publish') ? 'publish' : undefined;
    const secondaryActions = publishActions.filter((action) => action !== primaryAction && action !== publishActions[0]);

    const sidebar = (
        <div className="flex flex-col gap-4">
            <SitesCard
                entry={entry}
                organisation={organisation}
                pageId={pageId}
            />
            <RevisionsCard
                entry={entry}
                dirty={dirty}
                onShowHistory={showHistory}
            />
            {sidebarTab && (
                <BlueprintSections
                    sections={sidebarTab.sections.map((section) => ({ ...section, display: section.display ?? sidebarTab.display }))}
                    values={values}
                    renderField={renderField}
                    compact
                />
            )}
        </div>
    );

    return (
        <ContentEditorContext.Provider
            value={{ organisation, site: entry.site, options, errors: fieldErrors, disabled: !abilities.save || processing }}
        >
            <Head title={`${title} · Seiten · ${access.organisation.name}`} />

            <div
                ref={editorRef}
                className="flex flex-col gap-6"
            >
                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="text-muted-foreground -ml-2 size-8 shrink-0"
                                    asChild
                                >
                                    <Link
                                        href={route('organisations.pages.index', { organisation })}
                                        aria-label="Alle Seiten"
                                    >
                                        <ArrowLeft className="size-4" />
                                    </Link>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Alle Seiten</TooltipContent>
                        </Tooltip>
                        <div className="grid min-w-0 flex-1 gap-0.5">
                            <h2 className="flex min-w-0 items-center gap-2.5 text-2xl font-semibold tracking-tight">
                                <StatusDot status={status} />
                                <span className="truncate">{title}</span>
                            </h2>
                            <p className="text-muted-foreground text-sm">
                                {pageStatusLabels[status]} · {entry.sites.find((other) => other.handle === entry.site)?.name}
                                {screens.length > 0 && ` · Verwendet für: ${screens.join(', ')}`}
                            </p>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-muted-foreground"
                                        aria-label="Weitere Aktionen"
                                    >
                                        <Ellipsis className="size-5" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-56"
                                >
                                    {abilities.save && (
                                        <DropdownMenuItem
                                            disabled={processing || !dirty}
                                            onSelect={save}
                                        >
                                            <Save />
                                            Speichern
                                            <DropdownMenuShortcut>⌘S</DropdownMenuShortcut>
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuItem onSelect={showHistory}>
                                        <History />
                                        Verlauf anzeigen
                                    </DropdownMenuItem>
                                    {canDiscard && (
                                        <DropdownMenuItem
                                            disabled={processing}
                                            onSelect={() => void discard()}
                                        >
                                            <Undo2 />
                                            Änderungen verwerfen
                                        </DropdownMenuItem>
                                    )}
                                    {canDelete && (
                                        <>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                disabled={processing}
                                                onSelect={() => void destroy()}
                                            >
                                                <Trash2 />
                                                Seite löschen
                                            </DropdownMenuItem>
                                        </>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            {publishActions.length > 0 && (
                                <div className="flex">
                                    <Button
                                        disabled={processing}
                                        className={cn(secondaryActions.length > 0 && 'rounded-r-none')}
                                        onClick={() => openPanel(primaryAction ?? publishActions[0])}
                                    >
                                        {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Send className="size-4" />}
                                        {primaryAction
                                            ? dirty
                                                ? 'Speichern & veröffentlichen…'
                                                : 'Veröffentlichen…'
                                            : `${actionLabels[publishActions[0]]}…`}
                                    </Button>
                                    {secondaryActions.length > 0 && (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    size="icon"
                                                    disabled={processing}
                                                    className="border-primary-foreground/20 rounded-l-none border-l"
                                                    aria-label="Weitere Arten zu veröffentlichen"
                                                >
                                                    <ChevronDown className="size-4" />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                className="w-56"
                                            >
                                                {secondaryActions.map((action) => (
                                                    <DropdownMenuItem
                                                        key={action}
                                                        onSelect={() => openPanel(action)}
                                                    >
                                                        {action === 'revision' ? <Save /> : <EyeOff />}
                                                        {actionLabels[action]}…
                                                    </DropdownMenuItem>
                                                ))}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                    {isLocalization && (
                        <p className="text-muted-foreground text-sm">
                            Felder mit <Link2 className="inline size-3.5" /> kommen aus der Seite in {originName}. Sobald du eines änderst, hat diese
                            Sprache ihre eigene Fassung (<Unlink2 className="inline size-3.5" />
                            ).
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
                                onClick={() => {
                                    allowNextVisit();
                                    router.reload();
                                }}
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

                <div className={cn('grid gap-6', !narrow && 'grid-cols-[minmax(0,1fr)_320px] items-start')}>
                    <Tabs
                        value={shownTab}
                        onValueChange={chooseTab}
                        className="min-w-0 gap-4"
                    >
                        {tabHandles.length > 1 && (
                            <TabsList className={UNDERLINE_TABS}>
                                {mainTabs.map((tab) => (
                                    <TabsTrigger
                                        key={tab.handle}
                                        value={tab.handle}
                                        className={cn(UNDERLINE_TAB, tabHasErrors(tab) && 'text-destructive data-[state=active]:text-destructive')}
                                    >
                                        {tab.display}
                                        {tabHasErrors(tab) && <CircleAlert className="size-3.5" />}
                                    </TabsTrigger>
                                ))}
                                {narrow && (
                                    <TabsTrigger
                                        value={SIDEBAR_TAB}
                                        className={cn(
                                            UNDERLINE_TAB,
                                            sidebarTab && tabHasErrors(sidebarTab) && 'text-destructive data-[state=active]:text-destructive',
                                        )}
                                    >
                                        {sidebarTab?.display ?? 'Einstellungen'}
                                        {sidebarTab && tabHasErrors(sidebarTab) && <CircleAlert className="size-3.5" />}
                                    </TabsTrigger>
                                )}
                            </TabsList>
                        )}
                        {mainTabs.map((tab) => (
                            <TabsContent
                                key={tab.handle}
                                value={tab.handle}
                                className="flex flex-col gap-4"
                            >
                                {tab.instructions && <p className="text-muted-foreground text-sm">{tab.instructions}</p>}
                                <BlueprintSections
                                    sections={tab.sections.map((section) => ({ ...section, display: section.display ?? tab.display }))}
                                    values={values}
                                    renderField={renderField}
                                />
                            </TabsContent>
                        ))}
                        {narrow && <TabsContent value={SIDEBAR_TAB}>{sidebar}</TabsContent>}
                    </Tabs>

                    {!narrow && <aside className="sticky top-6">{sidebar}</aside>}
                </div>
            </div>

            <PublishPanel
                open={panelOpen}
                onOpenChange={setPanelOpen}
                actions={publishActions}
                initialAction={panelAction}
                dirty={dirty}
                originOfflineIn={originOffline && abilities.publish ? originName : null}
                alsoWithdrawnIn={publishedLocalizations.map((other) => other.name)}
                processing={processing}
                onSubmit={submitPanel}
            />
            <PendingChangesBar
                changeCount={changedFields.length}
                processing={processing}
                canSave={abilities.save}
                onReset={reset}
                onSave={save}
            />
            <RevisionHistory
                history={history}
                organisation={organisation}
                pageId={pageId}
                site={site}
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
