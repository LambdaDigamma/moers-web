import { DefaultContainer } from '@/components/default-container';
import { PriceChart } from '@/components/fuel/price-chart';
import { DataCredit, GradeSelector, PriceTime, StationPrices } from '@/components/fuel/price-info';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type Grade, type Period, type Series, type Station, address, grades, periods } from '@/lib/fuel';
import { router } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';

interface Props {
    station: Station;
    observedAt: string | null;
    stale: boolean;
    series: Series;
}

function FuelShow({ station, observedAt, stale, series }: Props) {
    const { grade, period } = series;
    const [loading, setLoading] = useState(false);
    const show = (nextGrade: Grade, nextPeriod: Period) => {
        if (nextGrade === grade && nextPeriod === period) return;
        router.get(
            route('fuel.show', { station: station.id }),
            { grade: nextGrade, period: nextPeriod },
            {
                only: ['series'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    return (
        <>
            <SeoHead
                title={station.name + ' · Spritpreise in Moers'}
                description={'E5, E10 und Diesel bei ' + station.name + ' in Moers. Preise und Verlauf für ' + address(station) + '.'}
            />
            <PageHeader
                size="compact"
                backLink={{ href: route('fuel.index', { grade }), label: 'Spritpreise in Moers' }}
                title={station.name}
                description={address(station)}
                actions={
                    <GradeSelector
                        grade={grade}
                        onChange={(next) => show(next, period)}
                    />
                }
            />
            <DefaultContainer className="py-6 md:py-8">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <StationPrices
                        station={station}
                        grade={grade}
                    />
                    {observedAt && (
                        <p className="text-muted-foreground text-sm">
                            <PriceTime
                                at={observedAt}
                                stale={stale}
                            />
                        </p>
                    )}
                </div>
                <section
                    aria-busy={loading}
                    className="bg-card mt-6 rounded-2xl border p-4 shadow-xs sm:p-6"
                >
                    <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                        <h2 className="font-display tracking-heading text-2xl font-semibold">Preisentwicklung für {grades[grade]}</h2>
                        <div
                            role="group"
                            aria-label="Zeitraum"
                            className="flex w-full justify-between sm:w-auto sm:gap-1"
                        >
                            {(Object.keys(periods) as Period[]).map((key) => (
                                <Button
                                    type="button"
                                    className="px-1.5 text-xs sm:px-4 sm:text-sm"
                                    key={key}
                                    aria-pressed={period === key}
                                    variant={period === key ? 'default' : 'ghost'}
                                    onClick={() => show(grade, key)}
                                >
                                    {periods[key]}
                                </Button>
                            ))}
                        </div>
                    </div>
                    <PriceChart series={series} />
                </section>
                <DataCredit archived={series.archived} />
            </DefaultContainer>
        </>
    );
}

FuelShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
export default FuelShow;
