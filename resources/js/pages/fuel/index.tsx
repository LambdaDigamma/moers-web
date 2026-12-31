import { DefaultContainer } from '@/components/default-container';
import { CheapestHours, DataCredit, GradeSelector, Price, PriceTime, StationPrices } from '@/components/fuel/price-info';
import { PriceMap } from '@/components/fuel/price-map';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import AppLayout from '@/layouts/app-layout';
import { type FuelTips, type Grade, type Snapshot, type Station, address, currentPrice, grades, sortByPrice } from '@/lib/fuel';
import { cn } from '@/lib/utils';
import { Link, router, useRemember } from '@inertiajs/react';
import { ChevronRight, Fuel, RefreshCw } from 'lucide-react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

interface Props {
    snapshot: Snapshot;
    initialGrade: Grade;
    tips: FuelTips | null;
    mapToken: string | null;
}

function StationList({
    stations,
    grade,
    selectedId,
    pinnedId,
    onPreview,
}: {
    stations: Station[];
    grade: Grade;
    selectedId: string;
    pinnedId: string;
    onPreview: (id: string | null) => void;
}) {
    const list = useRef<HTMLOListElement>(null);
    const active = useRef<HTMLAnchorElement>(null);
    useEffect(() => {
        if (!active.current || !list.current) return;
        const row = active.current.getBoundingClientRect();
        const container = list.current.getBoundingClientRect();
        if (row.top < container.top || row.bottom > container.bottom) {
            list.current.scrollTop += row.top - container.top - (container.height - row.height) / 2;
        }
    }, [pinnedId, grade]);

    return (
        <ol
            ref={list}
            onPointerLeave={() => onPreview(null)}
            className="divide-border max-h-[28rem] divide-y overflow-y-auto lg:h-full lg:max-h-none"
            aria-label={'Tankstellen nach ' + grades[grade] + '-Preis'}
        >
            {stations.map((station) => {
                const isSelected = station.id === selectedId;
                const price = currentPrice(station, grade);
                return (
                    <li key={station.id}>
                        <Link
                            ref={station.id === pinnedId ? active : undefined}
                            href={route('fuel.show', { station: station.id, grade })}
                            onPointerEnter={(event) => {
                                if (event.pointerType === 'mouse') onPreview(station.id);
                            }}
                            onFocus={() => onPreview(station.id)}
                            onBlur={() => onPreview(null)}
                            className={cn(
                                'focus-visible:outline-ring group relative flex items-center gap-3 px-4 py-4 focus-visible:outline-2 focus-visible:-outline-offset-2 sm:pl-5',
                                isSelected &&
                                    'bg-accent-50 dark:bg-accent-950 before:bg-accent-500 before:absolute before:inset-y-0 before:left-0 before:w-1',
                            )}
                        >
                            <span className="flex min-w-0 flex-1 flex-col gap-1">
                                <span className="font-display tracking-title leading-5 font-semibold">{station.name}</span>
                                <span className="text-muted-foreground text-sm">{address(station)}</span>
                            </span>
                            {price ? (
                                <span className="font-display tracking-heading text-xl font-semibold tabular-nums">
                                    <Price value={price} />
                                    <span className="sr-only"> €/l</span>
                                </span>
                            ) : (
                                <span className="text-muted-foreground text-right text-sm">{station.is_open ? 'Kein Preis' : 'Geschlossen'}</span>
                            )}
                            <span className="sr-only">Details und Verlauf</span>
                            <ChevronRight
                                className="text-muted-foreground group-hover:text-foreground size-4 shrink-0"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                );
            })}
        </ol>
    );
}

function FuelIndex({ snapshot, initialGrade: grade, tips, mapToken }: Props) {
    const [selection, select] = useRemember<string | null>(null, 'fuel.station');
    const [preview, setPreview] = useState<string | null>(null);
    const [mapFailed, setMapFailed] = useState(false);
    const [loading, setLoading] = useState(false);
    const stations = useMemo(() => sortByPrice(snapshot.stations, grade), [snapshot.stations, grade]);
    const pinned = stations.find((station) => station.id === selection) ?? stations[0];
    const selected = stations.find((station) => station.id === preview) ?? pinned;
    const average = snapshot.averages[grade];
    const showMap = mapToken && !mapFailed;
    const changeGrade = (nextGrade: Grade) => {
        if (nextGrade === grade) return;
        router.replace({
            url: route('fuel.index', { grade: nextGrade }, false),
            props: (props) => ({ ...props, initialGrade: nextGrade }),
            preserveScroll: true,
            preserveState: true,
        });
    };
    const refresh = () => {
        setLoading(true);
        router.reload({ only: ['snapshot', 'mapToken', 'tips'], onFinish: () => setLoading(false) });
    };

    return (
        <>
            <SeoHead
                title="Spritpreise in Moers"
                description="Vergleiche E5, E10 und Diesel an den Tankstellen in Moers. Finde günstige Preise auf der Karte und verfolge die Preisentwicklung."
            />
            <PageHeader
                size="compact"
                title="Spritpreise in Moers"
                description={
                    snapshot.observed_at && (
                        <span aria-live="polite">
                            {stations.length} {stations.length === 1 ? 'Tankstelle' : 'Tankstellen'}
                            {average ? (
                                <>
                                    {' '}
                                    · Ø <Price value={average} /> €/l für {grades[grade]}
                                </>
                            ) : (
                                <> · Kein Preis für {grades[grade]}</>
                            )}
                            {' · '}
                            <PriceTime
                                at={snapshot.observed_at}
                                stale={snapshot.stale}
                            />
                        </span>
                    )
                }
                actions={
                    selected && (
                        <>
                            <GradeSelector
                                grade={grade}
                                onChange={changeGrade}
                            />
                            <Button
                                variant="outline"
                                size="icon"
                                className="size-11 rounded-xl"
                                onClick={refresh}
                                disabled={loading}
                                aria-label="Preise aktualisieren"
                                title="Preise aktualisieren"
                            >
                                <RefreshCw className={cn(loading && 'animate-spin')} />
                            </Button>
                        </>
                    )
                }
            />
            <DefaultContainer className="py-6 md:py-8">
                {!selected ? (
                    <Empty className="border">
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <Fuel />
                            </EmptyMedia>
                            <EmptyTitle>Keine aktuellen Spritpreise verfügbar</EmptyTitle>
                            <EmptyDescription>
                                Die Preise für Moers konnten nicht geladen werden. Versuche es in ein paar Minuten erneut.
                            </EmptyDescription>
                        </EmptyHeader>
                        <Button
                            variant="outline"
                            onClick={refresh}
                            disabled={loading}
                        >
                            Erneut versuchen
                        </Button>
                    </Empty>
                ) : (
                    <>
                        {!showMap && (
                            <p
                                className="text-muted-foreground mb-4 text-sm"
                                role="status"
                            >
                                Die Karte ist zurzeit nicht verfügbar. Alle Tankstellen findest du in der Liste.
                            </p>
                        )}
                        <section
                            aria-label="Preisvergleich"
                            className="bg-card overflow-hidden rounded-2xl border shadow-xs"
                        >
                            <div className={cn('grid lg:h-[clamp(26rem,55vh,40rem)]', showMap && 'lg:grid-cols-[1.4fr_1fr]')}>
                                {showMap && (
                                    <PriceMap
                                        token={mapToken}
                                        stations={snapshot.stations}
                                        selection={selected.id}
                                        grade={grade}
                                        onSelect={select}
                                        onUnavailable={() => setMapFailed(true)}
                                    />
                                )}
                                <div className={cn('flex min-h-0 min-w-0 flex-col', showMap && 'border-t lg:border-t-0 lg:border-l')}>
                                    <div className="text-muted-foreground flex items-center justify-between gap-2 border-b px-4 py-3 text-sm font-medium sm:px-5">
                                        <span>Tankstellen</span>
                                        <span>{grades[grade]} in €/l</span>
                                    </div>
                                    <StationList
                                        stations={stations}
                                        grade={grade}
                                        selectedId={selected.id}
                                        pinnedId={pinned.id}
                                        onPreview={setPreview}
                                    />
                                </div>
                            </div>
                            <div className="border-t p-5 sm:px-6">
                                <StationPrices
                                    station={selected}
                                    grade={grade}
                                    details
                                />
                            </div>
                        </section>
                        {snapshot.counts[grade] > 0 && (
                            <p className="text-muted-foreground mt-3 text-sm">
                                Der Durchschnitt berücksichtigt {snapshot.counts[grade]}{' '}
                                {snapshot.counts[grade] === 1 ? 'geöffnete Tankstelle' : 'geöffnete Tankstellen'} mit {grades[grade]}-Preis.
                            </p>
                        )}
                    </>
                )}
                <CheapestHours
                    tips={tips}
                    grade={grade}
                />
                <DataCredit archived={tips?.archived} />
            </DefaultContainer>
        </>
    );
}

FuelIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
export default FuelIndex;
