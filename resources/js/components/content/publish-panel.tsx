import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { Modal, type ModalRef, visitModal } from '@inertiaui/modal-react';
import { CircleAlert, LoaderCircle } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

export type PublishAction = 'publish' | 'unpublish' | 'revision';

export const actionLabels: Record<PublishAction, string> = {
    publish: 'Veröffentlichen',
    unpublish: 'Zurückziehen',
    revision: 'Fassung sichern',
};

/**
 * A side panel for what changes the page's history: publishing, withdrawing or keeping a version,
 * each with an optional note. Publishing and keeping a version save open changes first.
 */
export function PublishPanel({
    open,
    onOpenChange,
    actions,
    initialAction,
    dirty,
    originOfflineIn,
    alsoWithdrawnIn,
    processing,
    onSubmit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The actions the user may take on the page as it is. */
    actions: PublishAction[];
    initialAction: PublishAction;
    dirty: boolean;
    /** The name of the origin's site while the origin is offline, which keeps this site offline too. */
    originOfflineIn: string | null;
    /** Sites whose published translations go offline with this page. */
    alsoWithdrawnIn: string[];
    processing: boolean;
    onSubmit: (action: PublishAction, message: string) => void;
}) {
    const modalName = `publish-panel-${useId()}`;
    const modalRef = useRef<ModalRef>(null);
    const wasOpen = useRef(false);
    const [action, setAction] = useState<PublishAction>(initialAction);
    const [message, setMessage] = useState('');
    const chosen = actions.includes(action) ? action : actions[0];

    useEffect(() => {
        if (open === wasOpen.current) {
            return;
        }

        wasOpen.current = open;

        if (open) {
            void visitModal(`#${modalName}`);
        } else {
            void modalRef.current?.close();
        }
    }, [open, modalName]);

    useEffect(() => {
        if (open) {
            setAction(initialAction);
            setMessage('');
        }
    }, [open, initialAction]);

    const explanations: Record<PublishAction, string> = {
        publish: dirty
            ? 'Speichert deine Änderungen und zeigt diese Sprache der Seite so in den Apps.'
            : 'Zeigt diese Sprache der Seite in den Apps, so wie sie gespeichert ist.',
        unpublish: 'Nimmt diese Sprache der Seite aus den Apps. Ihre Inhalte und der Verlauf bleiben erhalten.',
        revision: dirty
            ? 'Speichert deine Änderungen und hält sie im Verlauf fest, ohne sie zu veröffentlichen.'
            : 'Hält den gespeicherten Stand im Verlauf fest, ohne ihn zu veröffentlichen.',
    };

    return (
        <Modal
            ref={modalRef}
            name={modalName}
            slideover
            maxWidth="sm"
            fullscreenBelow="sm"
            title="Veröffentlichen"
            description="Was soll mit dieser Sprache der Seite geschehen?"
            partClasses={{ panel: 'p-4' }}
            onClose={() => onOpenChange(false)}
            footer={
                chosen !== undefined && (
                    <Button
                        disabled={processing}
                        variant={chosen === 'unpublish' ? 'destructive' : 'default'}
                        onClick={() => onSubmit(chosen, message)}
                    >
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {chosen === 'unpublish' && alsoWithdrawnIn.length > 0 ? 'In allen Sprachen zurückziehen' : actionLabels[chosen]}
                    </Button>
                )
            }
        >
            <div className="grid gap-4">
                {chosen === undefined ? (
                    <p className="text-muted-foreground text-sm">Du darfst diese Seite nicht veröffentlichen.</p>
                ) : (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="publish-action">Aktion</Label>
                            <Select
                                value={chosen}
                                onValueChange={(value) => setAction(value as PublishAction)}
                            >
                                <SelectTrigger id="publish-action">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {actions.map((option) => (
                                        <SelectItem
                                            key={option}
                                            value={option}
                                        >
                                            {actionLabels[option]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <p className="text-muted-foreground text-sm">{explanations[chosen]}</p>
                        </div>
                        {chosen === 'unpublish' && alsoWithdrawnIn.length > 0 && (
                            <Alert variant="destructive">
                                <CircleAlert className="size-4" />
                                <AlertDescription>
                                    Die Seite verschwindet auch in {alsoWithdrawnIn.join(', ')} aus den Apps. Jede Sprache musst du danach einzeln
                                    wieder veröffentlichen.
                                </AlertDescription>
                            </Alert>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="publish-message">Notiz (optional)</Label>
                            <Textarea
                                id="publish-message"
                                value={message}
                                maxLength={500}
                                onChange={(event) => setMessage(event.target.value)}
                                placeholder="Was hat sich geändert?"
                            />
                        </div>
                    </>
                )}
                {originOfflineIn !== null && (
                    <p className="text-muted-foreground text-sm">
                        Veröffentliche zuerst die Seite in {originOfflineIn}. Solange sie offline ist, ist es diese Sprache auch.
                    </p>
                )}
            </div>
        </Modal>
    );
}
