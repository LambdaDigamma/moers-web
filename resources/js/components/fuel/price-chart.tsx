import { Price } from '@/components/fuel/price-info';
import { useIsDarkTheme } from '@/hooks/use-appearance';
import { berlinDate, displayPrice, grades, resolutions, type Series } from '@/lib/fuel';
import { Chart as ChartJS, LineElement, LinearScale, PointElement, Tooltip, type ChartOptions } from 'chart.js';
import { Line } from 'react-chartjs-2';

ChartJS.register(LinearScale, LineElement, PointElement, Tooltip);

function label(timestamp: number, resolution: Series['resolution'], detailed = false) {
    if (resolution === 'month') return berlinDate(timestamp, { month: 'short', year: 'numeric' });
    if (resolution === 'day') return berlinDate(timestamp, { day: '2-digit', month: '2-digit', ...(detailed && { year: 'numeric' }) });
    if (resolution === 'sample' && !detailed) return berlinDate(timestamp, { timeStyle: 'short' });
    return berlinDate(timestamp, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
}

export function PriceChart({ series }: { series: Series }) {
    const dark = useIsDarkTheme();
    const { points, grade, resolution } = series;
    if (!points.length) {
        return (
            <p
                role="status"
                className="text-muted-foreground rounded-xl border border-dashed py-12 text-center text-sm"
            >
                Für {grades[grade]} liegen in diesem Zeitraum noch keine Preise vor.
            </p>
        );
    }

    const values = points.map((point) => point.price);
    const data = points.flatMap((point, index) => {
        const sample = { x: point.at * 1000, y: point.price };
        return point.gap_before && index ? [null, sample] : [sample];
    });
    const text = dark ? '#cdcdc9' : '#5a5d63';
    const color = dark ? '#ffce1f' : '#26282c';
    const options: ChartOptions<'line'> = {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { intersect: false, mode: 'nearest', axis: 'x' },
        plugins: {
            legend: { display: false },
            tooltip: {
                displayColors: false,
                callbacks: {
                    title: (items) => (items[0]?.parsed.x == null ? '' : label(items[0].parsed.x, resolution, true)),
                    label: (item) => grades[grade] + ' · ' + displayPrice(item.parsed.y) + ' €/l',
                },
            },
        },
        scales: {
            x: {
                type: 'linear',
                min: points[0].at * 1000,
                max: points[points.length - 1].at * 1000,
                grid: { display: false },
                ticks: {
                    color: text,
                    maxRotation: 0,
                    maxTicksLimit: 6,
                    autoSkip: true,
                    callback: (v) => (resolution === 'hour' ? label(Number(v), resolution).split(', ') : label(Number(v), resolution)),
                },
                afterBuildTicks: (axis) => {
                    const count = Math.min(points.length, axis.chart.width < 520 ? 3 : 6);
                    const step = (points.length - 1) / (count - 1);
                    axis.ticks = Array.from({ length: count }, (_, i) => ({ value: points[Math.round(i * step)].at * 1000 }));
                },
            },
            y: {
                type: 'linear',
                grace: '10%',
                grid: { color: dark ? '#3f4247' : '#e4e4e1' },
                ticks: { color: text, precision: 0, maxTicksLimit: 6, callback: (v) => displayPrice(Number(v)) },
            },
        },
    };

    return (
        <figure>
            <figcaption className="text-muted-foreground mb-5 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span>{resolutions[resolution]} in €/l</span>
                <span className="tabular-nums">
                    Tief <Price value={Math.min(...values)} /> € · Hoch <Price value={Math.max(...values)} /> €
                </span>
            </figcaption>
            {points.length > 1 ? (
                <div className="relative h-64 sm:h-80">
                    <Line
                        aria-label={'Preisentwicklung für ' + grades[grade] + ' in Euro je Liter'}
                        options={options}
                        data={{
                            datasets: [
                                {
                                    label: grades[grade],
                                    data,
                                    borderColor: color,
                                    backgroundColor: color,
                                    borderWidth: 2,
                                    pointRadius: points.length > 40 ? 1.5 : 3,
                                    pointHoverRadius: 5,
                                    pointHoverBackgroundColor: '#f5c400',
                                    stepped: resolution === 'sample' ? 'before' : false,
                                    spanGaps: false,
                                },
                            ],
                        }}
                    />
                </div>
            ) : (
                <p className="font-display py-6 text-3xl font-semibold">
                    <Price value={points[0].price} /> €/l
                </p>
            )}
            {series.from && series.to && (
                <p className="text-muted-foreground mt-3 text-sm">
                    {berlinDate(series.from, { dateStyle: 'medium', timeStyle: 'short' })} bis{' '}
                    {berlinDate(series.to, { dateStyle: 'medium', timeStyle: 'short' })} Uhr
                    {points.some((point) => point.gap_before) && ' · In den Lücken fehlen Messwerte.'}
                </p>
            )}
            <details className="mt-4 text-sm">
                <summary className="cursor-pointer font-medium">Preise als Tabelle</summary>
                <div className="mt-3 max-h-80 overflow-y-auto rounded-lg border">
                    <table className="w-full text-left tabular-nums">
                        <thead className="bg-muted sticky top-0">
                            <tr>
                                <th className="p-3">Zeitraum</th>
                                <th className="p-3 text-right">{grades[grade]} in €/l</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {points.map((point) => (
                                <tr key={point.at}>
                                    <td className="p-3">{label(point.at * 1000, resolution, true)}</td>
                                    <td className="p-3 text-right">
                                        <Price value={point.price} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}
