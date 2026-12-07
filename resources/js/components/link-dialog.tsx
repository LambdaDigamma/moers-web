import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Modal, ModalDescription, ModalFooter, ModalHeader, type ModalRef, ModalTitle, visitModal } from '@inertiaui/modal-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';

/** A link as a text mark keeps it: where it goes, and whether it opens a new window. */
export interface TextLink {
    href: string;
    target: '_blank' | null;
}

type Kind = 'url' | 'email' | 'phone';

const kinds: Record<Kind, { label: string; input: string; placeholder: string; type: string }> = {
    url: { label: 'Adresse', input: 'Adresse', placeholder: 'https://www.moers-festival.de', type: 'url' },
    email: { label: 'E-Mail', input: 'E-Mail-Adresse', placeholder: 'info@example.org', type: 'email' },
    phone: { label: 'Telefon', input: 'Telefonnummer', placeholder: '+49 2841 …', type: 'tel' },
};

/** Splits a stored address into what the dialog shows: its kind and the part after the scheme. */
function parse(href: string): { kind: Kind; text: string } {
    if (href.startsWith('mailto:')) {
        return { kind: 'email', text: href.slice('mailto:'.length) };
    }

    if (href.startsWith('tel:')) {
        return { kind: 'phone', text: href.slice('tel:'.length) };
    }

    return { kind: 'url', text: href };
}

/** The address to store, or why the input isn't one. Matches what the server accepts: http(s), mailto: and tel:. */
export function linkAddress(kind: Kind, input: string): { href: string } | { error: string } {
    const text = input.trim();

    if (kind === 'email') {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(text) ? { href: `mailto:${text}` } : { error: 'Gib eine E-Mail-Adresse wie name@example.org ein.' };
    }

    if (kind === 'phone') {
        const number = text.replace(/[\s()/-]/g, '');

        return /^\+?\d{3,}$/.test(number) ? { href: `tel:${number}` } : { error: 'Gib eine Telefonnummer aus Ziffern ein, gern mit +49.' };
    }

    const invalid = { error: 'Gib eine vollständige Adresse wie https://www.example.org ein.' };
    const withScheme = /^[a-z][a-z0-9+.-]*:/i.test(text) ? text : `https://${text}`;

    if (!URL.canParse(withScheme)) {
        return invalid;
    }

    const url = new URL(withScheme);

    return (url.protocol === 'https:' || url.protocol === 'http:') && url.hostname.includes('.') ? { href: url.href } : invalid;
}

/**
 * Sets, changes or removes a link on the selected text: a web address (optionally opening in a
 * new window), an e-mail address or a phone number.
 */
export function LinkDialog({
    open,
    onOpenChange,
    current,
    onApply,
    onRemove,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The link the selection already has, if any. */
    current: TextLink | null;
    onApply: (link: TextLink) => void;
    onRemove: () => void;
}) {
    const modalName = `link-dialog-${useId()}`;
    const modalRef = useRef<ModalRef>(null);
    const wasOpen = useRef(false);
    const afterClose = useRef<(() => void) | null>(null);
    const [kind, setKind] = useState<Kind>('url');
    const [text, setText] = useState('');
    const [newWindow, setNewWindow] = useState(false);
    const [error, setError] = useState<string | null>(null);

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
            const parsed = parse(current?.href ?? '');
            setKind(parsed.kind);
            setText(parsed.text);
            setNewWindow(current?.target === '_blank');
            setError(null);
        }
    }, [open, current]);

    const apply = (event: FormEvent) => {
        event.preventDefault();
        event.stopPropagation();
        const address = linkAddress(kind, text);

        if ('error' in address) {
            setError(address.error);

            return;
        }

        // Tiptap can focus its saved selection once the native dialog no longer makes the editor inert.
        afterClose.current = () => onApply({ href: address.href, target: kind === 'url' && newWindow ? '_blank' : null });
        onOpenChange(false);
    };

    return (
        <Modal
            ref={modalRef}
            name={modalName}
            maxWidth="md"
            onClose={() => onOpenChange(false)}
            onAfterLeave={() => {
                const callback = afterClose.current;
                afterClose.current = null;
                callback?.();
            }}
        >
            <form
                onSubmit={apply}
                noValidate
                className="grid gap-4"
            >
                <ModalHeader>
                    <ModalTitle>{current ? 'Link bearbeiten' : 'Link setzen'}</ModalTitle>
                    <ModalDescription>Wohin der markierte Text führt.</ModalDescription>
                </ModalHeader>
                <Tabs
                    value={kind}
                    onValueChange={(next) => {
                        setKind(next as Kind);
                        setError(null);
                    }}
                >
                    <TabsList className="w-full">
                        {(Object.keys(kinds) as Kind[]).map((key) => (
                            <TabsTrigger
                                key={key}
                                value={key}
                            >
                                {kinds[key].label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
                <div className="grid gap-2">
                    <Label htmlFor="link-dialog-address">{kinds[kind].input}</Label>
                    <Input
                        id="link-dialog-address"
                        type={kinds[kind].type}
                        inputMode={kind === 'phone' ? 'tel' : undefined}
                        value={text}
                        onChange={(event) => {
                            setText(event.target.value);
                            setError(null);
                        }}
                        placeholder={kinds[kind].placeholder}
                        aria-invalid={error !== null}
                        autoFocus
                    />
                    <InputError message={error ?? undefined} />
                </div>
                {kind === 'url' && (
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={newWindow}
                            onCheckedChange={setNewWindow}
                        />
                        In neuem Fenster öffnen
                    </label>
                )}
                <ModalFooter className="gap-2 sm:justify-between">
                    {current ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive hover:text-destructive"
                            onClick={() => {
                                afterClose.current = onRemove;
                                onOpenChange(false);
                            }}
                        >
                            Entfernen
                        </Button>
                    ) : (
                        <span />
                    )}
                    <span className="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button type="submit">Übernehmen</Button>
                    </span>
                </ModalFooter>
            </form>
        </Modal>
    );
}
