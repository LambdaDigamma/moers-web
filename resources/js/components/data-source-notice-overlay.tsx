import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/date-format';
import { type DataSource } from '@/types/data-source';
import { ExternalLink, Mail, Phone, TriangleAlert } from 'lucide-react';
import { ReactNode, useId } from 'react';

const reportHrefOf = (source: DataSource, email: string) => {
    const lastDelivery = formatDate(source.updated_at, { dateStyle: 'long', timeStyle: 'short' });
    const subject = `${source.name} liefert keine aktuellen Daten`;
    const body = `Hallo,\n\ndie Quelle „${source.name}“ liefert ${lastDelivery ? `seit dem ${lastDelivery} Uhr ` : ''}keine aktuellen Daten mehr. Könnten Sie die Datenübertragung bitte prüfen?\n\nVielen Dank`;

    return `mailto:${email}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
};

/**
 * Covers data whose source has a notice, such as a city system that stopped delivering, with that
 * notice and the contact of whoever runs the source. It disappears by itself once the source has
 * no notice anymore.
 */
export function DataSourceNoticeOverlay({ source, children }: { source: DataSource; children: ReactNode }) {
    const titleId = useId();
    const { notice, contact } = source;

    if (!notice) {
        return children;
    }

    return (
        <div className="grid">
            <div
                inert
                className="col-start-1 row-start-1 opacity-40 blur-[3px] grayscale select-none"
            >
                {children}
            </div>
            <div className="z-10 col-start-1 row-start-1 flex items-start justify-center">
                <section
                    aria-labelledby={titleId}
                    className="border-border bg-card sticky top-6 mt-2 flex w-full max-w-[40rem] flex-col gap-5 rounded-xl border p-6 shadow-[0_24px_48px_-16px_rgb(0_0_0/0.25)] sm:p-7"
                >
                    <div className="flex items-start gap-4">
                        <div className="bg-warning/10 text-warning flex size-10 shrink-0 items-center justify-center rounded-lg">
                            <TriangleAlert className="size-5" />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <h2
                                id={titleId}
                                className="font-display tracking-title text-lg leading-6 font-semibold"
                            >
                                {notice.title}
                            </h2>
                            <p className="text-muted-foreground text-[15px] leading-6">{notice.message}</p>
                            <p className="text-muted-foreground text-[15px] leading-6">
                                Die Angaben darunter sind veraltet.{contact ? ` Melde den Fehler gern hier: ${contact.name}.` : ''}
                            </p>
                        </div>
                    </div>
                    {(contact?.email || source.url) && (
                        <div className="flex flex-wrap items-center gap-2 sm:pl-14">
                            {contact?.email && (
                                <Button asChild>
                                    <a href={reportHrefOf(source, contact.email)}>
                                        <Mail data-icon="inline-start" />
                                        Fehler melden
                                    </a>
                                </Button>
                            )}
                            {source.url && (
                                <Button
                                    asChild
                                    variant="outline"
                                >
                                    <a
                                        href={source.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink data-icon="inline-start" />
                                        {source.name}
                                    </a>
                                </Button>
                            )}
                        </div>
                    )}
                    {(contact?.email || contact?.phone) && (
                        <p className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:pl-14">
                            {contact.email && (
                                <a
                                    href={`mailto:${contact.email}`}
                                    className="hover:text-foreground underline-offset-4 hover:underline"
                                >
                                    {contact.email}
                                </a>
                            )}
                            {contact.phone && (
                                <a
                                    href={`tel:${contact.phone.replace(/[^+\d]/g, '')}`}
                                    className="hover:text-foreground inline-flex items-center gap-1.5 underline-offset-4 hover:underline"
                                >
                                    <Phone className="size-3.5" />
                                    {contact.phone}
                                </a>
                            )}
                        </p>
                    )}
                </section>
            </div>
        </div>
    );
}
