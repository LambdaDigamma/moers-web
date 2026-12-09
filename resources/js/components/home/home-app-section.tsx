import appIcon from '@/../images/app/icon.webp';
import todayScreen from '@/../images/app/screen-heute.webp';
import newsScreen from '@/../images/app/screen-neuigkeiten.webp';
import eventsScreen from '@/../images/app/screen-veranstaltungen.webp';
import { DefaultContainer } from '@/components/default-container';
import { MobileAppBadge } from '@/components/mobile-app-badge';
import { cn } from '@/lib/utils';
import { type MobileAppLinks } from '@/types/home';
import { Bell, CalendarRange, CircleParking, Newspaper, Radio, Trash2, type LucideIcon } from 'lucide-react';

const features: { title: string; description: string; icon: LucideIcon }[] = [
    { title: 'Abfallkalender', description: 'Straße wählen und am Vorabend an die Abholung erinnert werden.', icon: Trash2 },
    { title: 'Live-Parkdaten', description: 'Freie Plätze in allen Parkhäusern der Innenstadt, in Echtzeit.', icon: CircleParking },
    { title: 'Stadt-News', description: 'Meldungen der Stadtverwaltung und lokaler Medien an einem Ort.', icon: Newspaper },
    { title: 'Veranstaltungen', description: 'Konzerte, Märkte und Vereinstermine – nach Tag und Thema gefiltert.', icon: CalendarRange },
    { title: 'Radio Moers', description: 'Den Lokalsender direkt in der App hören, egal wo du bist.', icon: Radio },
    { title: 'Erinnerungen', description: 'Push-Hinweise für Abfuhr, Lieblingstermine und wichtige Meldungen.', icon: Bell },
];

/** A real screenshot from the App Store listing in a device frame; corner radii and bezels scale with the phone's width. */
function AppScreenshot({ src, alt, className }: { src: string; alt: string; className?: string }) {
    return (
        <div className={cn('@container absolute', className)}>
            <div className="rounded-[17cqw] bg-linear-to-b from-[#4a4c51] via-[#1f2023] to-[#36383c] p-[1.2cqw] shadow-[0_32px_64px_-16px_rgb(0_0_0/0.75)]">
                <div className="rounded-[16cqw] bg-black p-[3cqw]">
                    <img
                        src={src}
                        alt={alt}
                        width={640}
                        height={1384}
                        loading="lazy"
                        decoding="async"
                        className="block h-auto w-full rounded-[13cqw]"
                    />
                </div>
            </div>
        </div>
    );
}

function AppShowcase() {
    return (
        <div className="relative h-[340px] sm:h-[400px] lg:h-full">
            <div
                aria-hidden="true"
                className="absolute top-16 left-1/2 size-[440px] -translate-x-1/2 bg-[radial-gradient(closest-side,rgb(245_196_0/0.2),transparent)]"
            />
            <AppScreenshot
                src={newsScreen}
                alt="Neuigkeiten aus Moers in der App"
                className="top-20 left-1/2 w-[170px] -translate-x-[128%] -rotate-[8deg] brightness-80 sm:w-[200px] lg:top-24 lg:w-[186px] xl:w-[210px]"
            />
            <AppScreenshot
                src={eventsScreen}
                alt="Veranstaltungskalender in der App"
                className="top-20 left-1/2 w-[170px] translate-x-[28%] rotate-[8deg] brightness-80 sm:w-[200px] lg:top-24 lg:w-[186px] xl:w-[210px]"
            />
            <AppScreenshot
                src={todayScreen}
                alt="Startseite der App mit den nächsten Leerungen"
                className="top-6 left-1/2 z-10 w-[210px] -translate-x-1/2 sm:w-[230px] lg:top-12 lg:w-[220px] xl:w-[248px]"
            />
        </div>
    );
}

export function HomeAppSection({ mobileApps }: { mobileApps: MobileAppLinks }) {
    return (
        <section className="bg-background">
            <DefaultContainer className="grid grid-cols-1 gap-12 py-14 md:py-20 lg:grid-cols-[400px_minmax(0,1fr)] lg:gap-20">
                <div className="flex flex-col gap-5">
                    <span className="text-eyebrow text-accent-700 dark:text-accent-400">Die App</span>
                    <h2 className="font-display tracking-display text-3xl leading-tight font-semibold md:text-4xl">
                        Deine Stadt.
                        <br />
                        Deine App.
                    </h2>
                    <p className="text-muted-foreground text-[17px] leading-7">
                        Mein Moers bündelt die wichtigsten Services der Stadt – gemacht für den schnellen Blick unterwegs. Kostenlos und ohne Werbung.
                    </p>
                </div>

                <ul className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                    {features.map((feature) => (
                        <li
                            key={feature.title}
                            className="border-border flex flex-col gap-3 border-t pt-5"
                        >
                            <feature.icon
                                className="text-foreground size-6"
                                strokeWidth={1.75}
                            />
                            <h3 className="font-display tracking-title text-lg leading-6 font-semibold">{feature.title}</h3>
                            <p className="text-muted-foreground text-[15px] leading-6">{feature.description}</p>
                        </li>
                    ))}
                </ul>
            </DefaultContainer>

            <DefaultContainer className="pb-14 md:pb-20">
                <div className="bg-hero-glow-side text-hero-foreground relative isolate grid overflow-hidden rounded-2xl lg:h-[480px] lg:grid-cols-[minmax(0,1fr)_minmax(0,0.85fr)] xl:grid-cols-2">
                    <div
                        aria-hidden="true"
                        className="bg-crest-dots absolute inset-0 -z-10 [--crest-dot:rgb(245_196_0/0.2)]"
                    />
                    <div className="flex flex-col gap-5 px-6 pt-12 sm:px-10 md:px-14 lg:justify-center lg:py-16 lg:pr-8 lg:pl-[72px]">
                        <div className="flex items-center gap-3.5">
                            <img
                                src={appIcon}
                                alt=""
                                width={192}
                                height={192}
                                className="size-14 rounded-[14px] shadow-[0_0_0_1px_rgb(255_255_255/0.14)]"
                            />
                            <div className="flex flex-col">
                                <span className="font-display tracking-title text-lg leading-6 font-semibold">Mein Moers</span>
                                <span className="text-hero-muted text-sm leading-5">Für iPhone und Android</span>
                            </div>
                        </div>
                        <h2 className="font-display tracking-display max-w-[460px] text-3xl leading-tight font-semibold md:text-4xl lg:max-w-[380px] xl:max-w-[460px]">
                            Moers in der Hosentasche.
                        </h2>
                        <p className="text-hero-muted max-w-[460px] text-[17px] leading-7 lg:max-w-[380px] xl:max-w-[460px]">
                            Lade dir Mein Moers kostenlos herunter – mit Erinnerungen für deine Abfuhrtermine und allem, was in der Stadt los ist.
                        </p>
                        <div className="flex flex-wrap items-center gap-3 pt-1">
                            <MobileAppBadge
                                href={mobileApps.ios_url}
                                platform="ios"
                            />
                            <MobileAppBadge
                                href={mobileApps.android_url}
                                platform="android"
                            />
                        </div>
                    </div>
                    <AppShowcase />
                </div>
            </DefaultContainer>
        </section>
    );
}
