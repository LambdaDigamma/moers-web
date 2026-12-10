import { DataSourceNoticeOverlay } from '@/components/data-source-notice-overlay';
import { DefaultContainer } from '@/components/default-container';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useIsDarkTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type DataSource } from '@/types/data-source';
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    LinearScale,
    LineElement,
    PointElement,
    Title,
    Tooltip,
    type ChartData,
    type ChartOptions,
} from 'chart.js';
import { format, parseISO } from 'date-fns';
import { de } from 'date-fns/locale';
import { motion } from 'framer-motion';
import { ExternalLink, Info, MapPin, Navigation, TrendingUp } from 'lucide-react';
import { ReactNode, useMemo, useState } from 'react';
import { Line } from 'react-chartjs-2';
import ParkingArea = Modules.Parking.Data.ParkingArea;

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Filler);

/** The value of a colour token of the current theme, for the canvas chart, which cannot use CSS classes. */
const themeColor = (token: string, fallback: string) =>
    (typeof document === 'undefined' ? '' : getComputedStyle(document.documentElement).getPropertyValue(token).trim()) || fallback;

interface OccupancyData {
    occupancy_rate: number | string;
    hour: number;
    hour_timestamp: string;
}

interface Props {
    parkingArea: ParkingArea;
    pastOccupancy: OccupancyData[];
    imageUrl: string | null;
    googleMapsUrl: string | null;
    lat: number | null;
    lng: number | null;
    source: DataSource;
}

const ParkingShow = ({ parkingArea, pastOccupancy, imageUrl, googleMapsUrl, lat, lng, source }: Props) => {
    const [mapFailed, setMapFailed] = useState(false);
    const mapImageUrl = imageUrl && !mapFailed ? imageUrl : null;

    const freeSites = useMemo(() => {
        if (parkingArea.capacity === null || parkingArea.occupied === null) return null;
        return Math.max(0, parkingArea.capacity - parkingArea.occupied);
    }, [parkingArea]);

    const occupancyPercentage = useMemo(() => {
        if (!parkingArea.capacity || parkingArea.occupied === null) return 0;
        return Math.min(100, Math.round((parkingArea.occupied / parkingArea.capacity) * 100));
    }, [parkingArea]);

    const isDark = useIsDarkTheme();
    const chartColors = useMemo(
        () => ({
            line: themeColor('--muted-foreground', '#5a5d63'),
            text: themeColor('--muted-foreground', '#5a5d63'),
            grid: themeColor('--border', '#e4e4e1'),
            surface: themeColor('--popover', '#ffffff'),
            surfaceText: themeColor('--popover-foreground', '#17191c'),
        }),
        // The tokens are read from <html> and change with its theme class, which the linter cannot see.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [isDark],
    );

    const chartData = useMemo<ChartData<'line'>>(() => {
        const labels = pastOccupancy.map((d) => `${String(d.hour).padStart(2, '0')}:00`);
        const data = pastOccupancy.map((d) => Number(d.occupancy_rate) * 100);

        return {
            labels,
            datasets: [
                {
                    label: 'Belegung',
                    data,
                    fill: true,
                    borderColor: chartColors.line,
                    borderWidth: 2,
                    backgroundColor: (context) => {
                        const chart = context.chart;
                        const { ctx, chartArea } = chart;
                        if (!chartArea) return undefined;
                        const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                        gradient.addColorStop(0, `${chartColors.line}26`);
                        gradient.addColorStop(1, `${chartColors.line}00`);
                        return gradient;
                    },
                    tension: 0.3,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    pointHoverBackgroundColor: chartColors.line,
                    pointHoverBorderColor: chartColors.surface,
                    pointHoverBorderWidth: 2,
                },
            ],
        };
    }, [pastOccupancy, chartColors]);

    const chartOptions: ChartOptions<'line'> = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
            intersect: false,
            mode: 'index' as const,
        },
        plugins: {
            legend: {
                display: false,
            },
            tooltip: {
                backgroundColor: chartColors.surface,
                titleColor: chartColors.surfaceText,
                bodyColor: chartColors.surfaceText,
                borderColor: chartColors.grid,
                borderWidth: 1,
                padding: 10,
                boxPadding: 4,
                usePointStyle: true,
                callbacks: {
                    label: (context) => ` ${(context.parsed.y ?? 0).toFixed(1)}% belegt`,
                },
            },
        },
        scales: {
            y: {
                beginAtZero: true,
                max: 100,
                ticks: {
                    callback: (value) => `${value}%`,
                    stepSize: 25,
                    font: { size: 11 },
                    color: chartColors.text,
                },
                grid: {
                    color: chartColors.grid,
                },
            },
            x: {
                ticks: {
                    font: { size: 11 },
                    color: chartColors.text,
                    maxRotation: 0,
                    autoSkip: true,
                    maxTicksLimit: 8,
                },
                grid: {
                    display: false,
                },
            },
        },
    };

    return (
        <>
            <SeoHead
                title={`${parkingArea.name} - Parken in Moers`}
                description={`Aktuelle Belegung, Öffnungsstatus und Standortinformationen für ${parkingArea.name} in Moers.`}
            />

            <div className="bg-background min-h-screen">
                <PageHeader
                    size="compact"
                    backLink={{ href: route('parking-areas.index'), label: 'Alle Parkhäuser' }}
                    badge={source.status === 'ok' ? 'Parkhäuser live' : 'Parkhäuser'}
                    title={parkingArea.name}
                    description={`Moers Innenstadt · ${parkingArea.state === 'open' ? 'Geöffnet' : 'Geschlossen'}`}
                    actions={
                        googleMapsUrl && (
                            <Button asChild>
                                <a
                                    href={googleMapsUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Navigation data-icon="inline-start" />
                                    Route planen
                                </a>
                            </Button>
                        )
                    }
                />
                <DefaultContainer className="py-8">
                    <DataSourceNoticeOverlay source={source}>
                        <div className="grid gap-5 lg:grid-cols-3">
                            {/* Main Status Column */}
                            <div className="space-y-5 lg:col-span-1">
                                <motion.div
                                    initial={{ opacity: 0, scale: 0.98 }}
                                    animate={{ opacity: 1, scale: 1 }}
                                    transition={{ delay: 0.3 }}
                                >
                                    <Card className="gap-0 overflow-hidden py-0">
                                        <CardHeader className="border-border border-b px-5 py-3.5">
                                            <div className="flex items-center justify-between">
                                                <CardTitle className="text-sm font-semibold">Verfügbarkeit</CardTitle>
                                                <Badge variant="outline">
                                                    <span className="bg-success size-1.5 rounded-full" />
                                                    Live
                                                </Badge>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="p-5">
                                            <div className="flex flex-col items-center justify-center pt-2">
                                                <div className="relative h-40 w-40">
                                                    <svg
                                                        className="h-full w-full"
                                                        viewBox="0 0 100 100"
                                                    >
                                                        <circle
                                                            className="text-secondary stroke-current"
                                                            strokeWidth="6"
                                                            fill="transparent"
                                                            r="44"
                                                            cx="50"
                                                            cy="50"
                                                        />
                                                        <motion.circle
                                                            className="text-foreground stroke-current"
                                                            strokeWidth="6"
                                                            strokeLinecap="round"
                                                            fill="transparent"
                                                            r="44"
                                                            cx="50"
                                                            cy="50"
                                                            initial={{ strokeDasharray: '0 277' }}
                                                            animate={{ strokeDasharray: `${(occupancyPercentage * 277) / 100} 277` }}
                                                            transition={{ duration: 1, ease: 'easeOut' }}
                                                            style={{ transform: 'rotate(-90deg)', transformOrigin: '50% 50%' }}
                                                        />
                                                    </svg>
                                                    <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                                                        <span className="font-display tracking-heading text-foreground text-4xl font-semibold tabular-nums">
                                                            {freeSites ?? '—'}
                                                        </span>
                                                        <span className="text-muted-foreground text-xs font-medium">Plätze frei</span>
                                                    </div>
                                                </div>

                                                <div className="mt-6 grid w-full grid-cols-2 gap-3">
                                                    <div className="bg-muted dark:bg-background/60 rounded-lg px-3 py-2.5">
                                                        <div className="text-muted-foreground text-xs font-medium">Gesamt</div>
                                                        <div className="text-foreground text-lg font-semibold tabular-nums">
                                                            {parkingArea.capacity ?? '—'}
                                                        </div>
                                                    </div>
                                                    <div className="bg-muted dark:bg-background/60 rounded-lg px-3 py-2.5">
                                                        <div className="text-muted-foreground text-xs font-medium">Belegt</div>
                                                        <div className="text-foreground text-lg font-semibold tabular-nums">
                                                            {parkingArea.occupied ?? '—'}
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="border-border mt-5 space-y-2 border-t pt-4">
                                                <div className="flex items-center justify-between text-sm">
                                                    <span className="text-muted-foreground">Auslastung</span>
                                                    <span
                                                        className={cn(
                                                            'font-semibold tabular-nums',
                                                            occupancyPercentage > 90 ? 'text-warning' : 'text-foreground',
                                                        )}
                                                    >
                                                        {occupancyPercentage}%
                                                    </span>
                                                </div>
                                                <div className="bg-secondary h-1.5 w-full overflow-hidden rounded-full">
                                                    <motion.div
                                                        className={`h-full ${occupancyPercentage > 90 ? 'bg-warning' : 'bg-foreground'}`}
                                                        initial={{ width: 0 }}
                                                        animate={{ width: `${occupancyPercentage}%` }}
                                                        transition={{ duration: 0.8 }}
                                                    />
                                                </div>
                                                {parkingArea.updated_at && (
                                                    <p className="text-muted-foreground pt-2 text-xs">
                                                        Aktualisiert um {format(parseISO(parkingArea.updated_at), 'HH:mm', { locale: de })} Uhr
                                                    </p>
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                </motion.div>

                                <motion.div
                                    initial={{ opacity: 0, y: 5 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    transition={{ delay: 0.5 }}
                                    className="border-border bg-muted rounded-xl border p-4"
                                >
                                    <div className="flex gap-3">
                                        <Info className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                        <div className="text-muted-foreground text-xs leading-relaxed">
                                            Die Daten werden automatisch von den Parkhaussystemen übermittelt und alle 5 Minuten aktualisiert.
                                        </div>
                                    </div>
                                </motion.div>
                            </div>

                            {/* Chart and Map Column */}
                            <div className="space-y-6 lg:col-span-2">
                                <motion.div
                                    initial={{ opacity: 0, y: 10 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    transition={{ delay: 0.4 }}
                                >
                                    <Card className="gap-0 py-0">
                                        <CardHeader className="border-border border-b px-5 py-3.5">
                                            <div className="flex items-center justify-between">
                                                <div className="space-y-0.5">
                                                    <CardTitle className="text-sm font-semibold">Historischer Verlauf</CardTitle>
                                                    <CardDescription className="text-xs">Belegung der letzten 24 Stunden</CardDescription>
                                                </div>
                                                <TrendingUp className="text-muted-foreground size-4" />
                                            </div>
                                        </CardHeader>
                                        <CardContent className="p-5">
                                            <div className="h-[260px] w-full">
                                                {pastOccupancy.length > 0 ? (
                                                    <Line
                                                        data={chartData}
                                                        options={chartOptions}
                                                    />
                                                ) : (
                                                    <div className="border-border flex h-full flex-col items-center justify-center gap-2 rounded-xl border border-dashed">
                                                        <TrendingUp className="text-muted-foreground size-5" />
                                                        <div className="text-muted-foreground text-sm">Keine historischen Daten verfügbar</div>
                                                    </div>
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                </motion.div>

                                {lat != null && lng != null ? (
                                    <motion.div
                                        initial={{ opacity: 0, y: 10 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        transition={{ delay: 0.6 }}
                                    >
                                        <Card className="gap-0 overflow-hidden py-0">
                                            <CardHeader className="border-border border-b px-5 py-3.5">
                                                <CardTitle className="text-sm font-semibold">Standort</CardTitle>
                                            </CardHeader>
                                            <CardContent className="p-0">
                                                {mapImageUrl ? (
                                                    <div className="bg-muted aspect-video w-full overflow-hidden md:aspect-[21/9]">
                                                        <img
                                                            src={mapImageUrl}
                                                            alt={`Karte mit dem Standort von ${parkingArea.name}`}
                                                            onError={() => setMapFailed(true)}
                                                            className="h-full w-full object-cover"
                                                        />
                                                    </div>
                                                ) : null}
                                                <div className="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <div className="bg-muted text-foreground flex size-10 shrink-0 items-center justify-center rounded-lg">
                                                            <MapPin className="size-5" />
                                                        </div>
                                                        <div className="min-w-0">
                                                            <div className="text-foreground truncate text-sm font-semibold">{parkingArea.name}</div>
                                                            <div className="text-muted-foreground text-xs">Moers</div>
                                                        </div>
                                                    </div>
                                                    <div className="flex gap-2">
                                                        {googleMapsUrl && (
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                className="flex-1 sm:flex-none"
                                                            >
                                                                <a
                                                                    href={googleMapsUrl}
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                >
                                                                    <Navigation className="size-4" />
                                                                    Route planen
                                                                </a>
                                                            </Button>
                                                        )}
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="flex-1 sm:flex-none"
                                                        >
                                                            <a
                                                                href={`https://www.google.com/maps/search/?api=1&query=${lat},${lng}`}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                            >
                                                                <ExternalLink className="size-4" />
                                                                Auf Karte öffnen
                                                            </a>
                                                        </Button>
                                                    </div>
                                                </div>
                                            </CardContent>
                                        </Card>
                                    </motion.div>
                                ) : null}
                            </div>
                        </div>
                    </DataSourceNoticeOverlay>
                </DefaultContainer>
            </div>
        </>
    );
};

ParkingShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

export default ParkingShow;
