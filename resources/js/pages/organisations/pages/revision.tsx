import { BlueprintSections } from '@/components/content/blueprint-sections';
import { ContentEditorContext, type PickerItem } from '@/components/content/editor-context';
import { Field } from '@/components/content/field';
import { actionLabels, type HistoryItem } from '@/components/content/revision-history';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/date-format';
import { router, usePage } from '@inertiajs/react';
import { confirm, Modal } from '@inertiaui/modal-react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';

export default function RevisionPreview({
    entry,
    revision,
    organisation,
    options,
    canRestore,
}: {
    entry: Modules.Content.Data.EntryEditorData;
    revision: HistoryItem;
    organisation: string;
    options: Record<string, PickerItem[]>;
    canRestore: boolean;
}) {
    const page = usePage<{ entry?: Modules.Content.Data.EntryEditorData; errors: Record<string, string> }>();
    const [processing, setProcessing] = useState(false);

    const restore = async () => {
        if (
            processing ||
            !(await confirm({
                title: 'Diese Fassung wiederherstellen?',
                description: `${
                    entry.published
                        ? 'Deine Arbeitskopie wird durch diese Fassung ersetzt. Die Apps zeigen sie erst, wenn du veröffentlichst.'
                        : 'Die Seite wird durch diese Fassung ersetzt.'
                } Ungespeicherte Änderungen gehen verloren.`,
                confirmText: 'Wiederherstellen',
                cancelText: 'Abbrechen',
                variant: 'destructive',
            }))
        ) {
            return;
        }

        router.post(
            route('organisations.pages.restore', { organisation, page: entry.originId ?? entry.id, revision: revision.id }),
            {
                version: page.props.entry?.version ?? entry.version,
                site: entry.originId ? entry.site : undefined,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Modal
            slideover
            maxWidth="2xl"
            fullscreenBelow="sm"
            title={`${actionLabels[revision.action]}${revision.createdAt ? ` · ${formatDate(revision.createdAt, { dateStyle: 'medium', timeStyle: 'short' })}` : ''}`}
            description={revision.message ?? 'So sah diese Sprache der Seite in dieser Fassung aus.'}
            footer={
                canRestore && (
                    <Button
                        disabled={processing}
                        onClick={restore}
                    >
                        <RotateCcw />
                        Wiederherstellen
                    </Button>
                )
            }
        >
            {Object.entries(page.props.errors).map(([field, message]) => (
                <InputError
                    key={field}
                    message={message}
                />
            ))}
            <ContentEditorContext.Provider value={{ organisation, site: entry.site, options, errors: {}, disabled: true }}>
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
        </Modal>
    );
}
