import { cn } from '@/lib/utils';

export function RubbishSource({ className }: { className?: string }) {
    return (
        <p className={cn('text-muted-foreground text-xs leading-5', className)}>
            Abholtermine von{' '}
            <a
                href="https://abfallkalender.enni.de/"
                className="underline underline-offset-2"
            >
                ENNI, abfallkalender.enni.de
            </a>{' '}
            ·{' '}
            <a
                href="https://www.govdata.de/dl-de/by-2-0"
                rel="license"
                className="underline underline-offset-2"
            >
                dl-de/by-2-0
            </a>{' '}
            · Daten für Mein Moers aufbereitet
        </p>
    );
}
