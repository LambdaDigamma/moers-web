import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface NewsSection {
    id: number;
    key: string;
    title: string | null;
    displayTitle: string | null;
    show_title: boolean;
    layout: string;
    item_limit: number;
    manual_order: boolean;
    link_title: string | null;
    link_url: string | null;
    is_active: boolean;
    feed_ids: number[];
}

interface FeedOption {
    id: number;
    name: string;
}

interface LayoutOption {
    value: string;
    label: string;
    description: string;
}

interface NewsTabProps {
    sections: NewsSection[];
    feeds: FeedOption[];
    layouts: LayoutOption[];
    maxItems: number;
    canArrange: boolean;
}

type SectionForm = {
    key: string;
    title: string;
    show_title: boolean;
    layout: string;
    item_limit: number;
    manual_order: boolean;
    link_title: string;
    link_url: string;
    is_active: boolean;
    feed_ids: number[];
};

function emptyForm(layouts: LayoutOption[]): SectionForm {
    return {
        key: '',
        title: '',
        show_title: true,
        layout: layouts.find((layout) => layout.value === 'list')?.value ?? layouts[0]?.value ?? '',
        item_limit: 10,
        manual_order: false,
        link_title: '',
        link_url: '',
        is_active: true,
        feed_ids: [],
    };
}

function formOf(section: NewsSection): SectionForm {
    return {
        key: section.key,
        title: section.title ?? '',
        show_title: section.show_title,
        layout: section.layout,
        item_limit: section.item_limit,
        manual_order: section.manual_order,
        link_title: section.link_title ?? '',
        link_url: section.link_url ?? '',
        is_active: section.is_active,
        feed_ids: section.feed_ids,
    };
}

function SectionDialog({
    section,
    feeds,
    layouts,
    maxItems,
    open,
    onOpenChange,
}: {
    section: NewsSection | null;
    feeds: FeedOption[];
    layouts: LayoutOption[];
    maxItems: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;
    const { data, setData, transform, post, put, errors, processing } = useForm<SectionForm>(section ? formOf(section) : emptyForm(layouts));

    transform((form) => ({
        ...form,
        title: form.title.trim() === '' ? null : form.title,
        link_title: form.link_title.trim() === '' ? null : form.link_title,
        link_url: form.link_url.trim() === '' ? null : form.link_url,
        feed_ids: feeds.map((feed) => feed.id).filter((id) => form.feed_ids.includes(id)),
    }));

    const toggleFeed = (feedId: number, checked: boolean) => {
        setData('feed_ids', checked ? [...data.feed_ids, feedId] : data.feed_ids.filter((id) => id !== feedId));
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (section) {
            put(route('organisations.news-tab.update', { organisation: access.organisation.slug, section: section.id }), options);
        } else {
            post(route('organisations.news-tab.store', { organisation: access.organisation.slug }), options);
        }
    };

    const selectedLayout = layouts.find((layout) => layout.value === data.layout);

    return (
        <Dialog
            open={open}
            onOpenChange={onOpenChange}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{section ? 'Bereich bearbeiten' : 'Neuer Bereich'}</DialogTitle>
                    <DialogDescription>Ein Bereich zeigt die neuesten Beiträge seiner Feeds in der gewählten Darstellung.</DialogDescription>
                </DialogHeader>

                <form
                    onSubmit={submit}
                    className="grid gap-6"
                >
                    <div className="grid gap-6 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="key">Kennung</Label>
                            <Input
                                id="key"
                                value={data.key}
                                onChange={(event) => setData('key', event.target.value)}
                                placeholder="neuigkeiten"
                                required
                            />
                            <p className="text-muted-foreground text-xs">
                                Die Apps erkennen den Bereich daran. Nur Kleinbuchstaben, Ziffern und Bindestriche.
                            </p>
                            <InputError message={errors.key} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="title">Titel</Label>
                            <Input
                                id="title"
                                value={data.title}
                                onChange={(event) => setData('title', event.target.value)}
                                placeholder="Name des ersten Feeds"
                                disabled={!data.show_title}
                            />
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={data.show_title}
                                    onCheckedChange={(checked) => setData('show_title', checked === true)}
                                />
                                Titel anzeigen
                            </label>
                            <InputError message={errors.title} />
                        </div>
                    </div>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="layout">Darstellung</Label>
                            <Select
                                value={data.layout}
                                onValueChange={(value) => setData('layout', value)}
                            >
                                <SelectTrigger id="layout">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {layouts.map((layout) => (
                                        <SelectItem
                                            key={layout.value}
                                            value={layout.value}
                                        >
                                            {layout.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {selectedLayout && <p className="text-muted-foreground text-xs">{selectedLayout.description}</p>}
                            <InputError message={errors.layout} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="item_limit">Höchstens so viele Beiträge</Label>
                            <Input
                                id="item_limit"
                                type="number"
                                min={1}
                                max={maxItems}
                                value={data.item_limit}
                                onChange={(event) => setData('item_limit', Number(event.target.value))}
                                required
                            />
                            <InputError message={errors.item_limit} />
                        </div>
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">Feeds</legend>
                        {feeds.length === 0 && <p className="text-muted-foreground text-sm">Diese Organisation hat noch keine Feeds.</p>}
                        <div className="grid gap-2 sm:grid-cols-2">
                            {feeds.map((feed) => (
                                <label
                                    key={feed.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={data.feed_ids.includes(feed.id)}
                                        onCheckedChange={(checked) => toggleFeed(feed.id, checked === true)}
                                    />
                                    {feed.name}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.feed_ids ?? Object.entries(errors).find(([field]) => field.startsWith('feed_ids.'))?.[1]} />
                        <label className="mt-2 flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={data.manual_order}
                                onCheckedChange={(checked) => setData('manual_order', checked === true)}
                            />
                            Eigene Reihenfolge des Feeds zuerst (nur mit einem Feed)
                        </label>
                        <InputError message={errors.manual_order} />
                    </fieldset>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="link_title">Link-Text</Label>
                            <Input
                                id="link_title"
                                value={data.link_title}
                                onChange={(event) => setData('link_title', event.target.value)}
                                placeholder="@moersfestival"
                            />
                            <InputError message={errors.link_title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="link_url">Link-Adresse</Label>
                            <Input
                                id="link_url"
                                type="url"
                                value={data.link_url}
                                onChange={(event) => setData('link_url', event.target.value)}
                                placeholder="https://"
                            />
                            <InputError message={errors.link_url} />
                        </div>
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={data.is_active}
                            onCheckedChange={(checked) => setData('is_active', checked === true)}
                        />
                        In den Apps anzeigen
                    </label>

                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                        >
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Speichern
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function NewsTab({ sections, feeds, layouts, maxItems, canArrange }: NewsTabProps) {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;
    const [editing, setEditing] = useState<NewsSection | 'new' | null>(null);

    const feedName = (id: number) => feeds.find((feed) => feed.id === id)?.name ?? `Feed ${id}`;
    const layoutLabel = (value: string) => layouts.find((layout) => layout.value === value)?.label ?? value;

    const move = (index: number, offset: number) => {
        const ids = sections.map((section) => section.id);
        const [moved] = ids.splice(index, 1);
        ids.splice(index + offset, 0, moved);
        router.put(
            route('organisations.news-tab.reorder', { organisation: access.organisation.slug }),
            { section_ids: ids },
            { preserveScroll: true },
        );
    };

    const remove = (section: NewsSection) => {
        router.delete(route('organisations.news-tab.destroy', { organisation: access.organisation.slug, section: section.id }), {
            preserveScroll: true,
        });
    };

    return (
        <OrganisationTabPage>
            <Head title={`News-Tab · ${access.organisation.name}`} />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    title="News-Tab"
                    description="Die Bereiche des News-Tabs in den Apps, von oben nach unten. Leere Bereiche blenden die Apps aus; Änderungen erscheinen innerhalb einer Minute."
                />
                {canArrange && (
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="size-4" />
                        Neuer Bereich
                    </Button>
                )}
            </div>

            <div className="flex max-w-3xl flex-col gap-4">
                {sections.length === 0 && (
                    <Card>
                        <CardContent className="text-muted-foreground py-6 text-sm">Der News-Tab hat noch keine Bereiche.</CardContent>
                    </Card>
                )}

                {sections.map((section, index) => (
                    <Card
                        key={section.id}
                        className={section.is_active ? undefined : 'opacity-60'}
                    >
                        <CardHeader className="flex flex-row items-start justify-between gap-4">
                            <div className="grid gap-1.5">
                                <CardTitle className="flex flex-wrap items-center gap-2">
                                    {section.displayTitle ?? <span className="text-muted-foreground italic">Ohne Titel</span>}
                                    <Badge variant="outline">{layoutLabel(section.layout)}</Badge>
                                    {!section.is_active && <Badge variant="secondary">Ausgeblendet</Badge>}
                                </CardTitle>
                                <CardDescription>
                                    {section.feed_ids.map(feedName).join(', ')} · bis zu {section.item_limit} Beiträge
                                    {section.manual_order && ' · eigene Reihenfolge'}
                                    {section.link_title && ` · Link „${section.link_title}“`}
                                </CardDescription>
                                <p className="text-muted-foreground font-mono text-xs">{section.key}</p>
                            </div>
                            {canArrange && (
                                <div className="flex shrink-0 items-center gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Nach oben"
                                        disabled={index === 0}
                                        onClick={() => move(index, -1)}
                                    >
                                        <ArrowUp className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Nach unten"
                                        disabled={index === sections.length - 1}
                                        onClick={() => move(index, 1)}
                                    >
                                        <ArrowDown className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Bearbeiten"
                                        onClick={() => setEditing(section)}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <AlertDialog>
                                        <AlertDialogTrigger asChild>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Entfernen"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </AlertDialogTrigger>
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>Bereich entfernen?</AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    Der Bereich verschwindet aus dem News-Tab. Die Feeds und ihre Beiträge bleiben erhalten.
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            <AlertDialogFooter>
                                                <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                                <AlertDialogAction
                                                    type="button"
                                                    className="bg-destructive hover:bg-destructive/90 text-white"
                                                    onClick={() => remove(section)}
                                                >
                                                    Entfernen
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                </div>
                            )}
                        </CardHeader>
                    </Card>
                ))}
            </div>

            {editing !== null && (
                <SectionDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    section={editing === 'new' ? null : editing}
                    feeds={feeds}
                    layouts={layouts}
                    maxItems={maxItems}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                />
            )}
        </OrganisationTabPage>
    );
}
