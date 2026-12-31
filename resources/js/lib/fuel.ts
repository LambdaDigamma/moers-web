export const grades = { e5: 'E5', e10: 'E10', diesel: 'Diesel' };
export const periods = { '24h': '24 Std.', '7d': '7 Tage', '30d': '30 Tage', '1y': '1 Jahr', all: 'Gesamt' };
export const resolutions = { sample: 'Einzelpreise', hour: 'Stundenmittel', day: 'Tagesmittel', month: 'Monatsmittel' };

export type Grade = keyof typeof grades;
export type Period = keyof typeof periods;
export const gradeKeys = Object.keys(grades) as Grade[];
export type Station = {
    id: string;
    name: string;
    brand: string | null;
    street: string;
    house_number: string | null;
    post_code: string;
    city: string;
    latitude: number;
    longitude: number;
    is_open?: boolean;
} & Partial<Record<Grade, number | null>>;

export interface Snapshot {
    observed_at: string | null;
    stale: boolean;
    stations: Station[];
    averages: Record<Grade, number | null>;
    counts: Record<Grade, number>;
}

export interface FuelTips {
    from: string;
    to: string;
    archived: boolean;
    grades: Record<Grade, Array<{ weekday: number; hour: number; price: number; weeks: number }>>;
}

export interface Series {
    grade: Grade;
    period: Period;
    resolution: keyof typeof resolutions;
    from: string | null;
    to: string | null;
    archived: boolean;
    points: Array<{ at: number; price: number; gap_before: boolean }>;
}

const priceFormatter = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
export const formatPrice = (value: number | null | undefined) => (value ? priceFormatter.format(value / 1000) : '–');
export const displayPrice = (value: number | null | undefined) => formatPrice(value).replace(/\d$/, (digit) => '⁰¹²³⁴⁵⁶⁷⁸⁹'[Number(digit)]);
export const currentPrice = (station: Station, grade: Grade) => (station.is_open ? (station[grade] ?? null) : null);
export const address = (station: Station) =>
    [[station.street, station.house_number].filter(Boolean).join(' '), [station.post_code, station.city].filter(Boolean).join(' ')]
        .filter(Boolean)
        .join(', ');
export const berlinDate = (value: string | number, options: Intl.DateTimeFormatOptions = { dateStyle: 'medium' }) =>
    new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', ...options }).format(new Date(value));

export function sortByPrice(stations: Station[], grade: Grade): Station[] {
    const rank = (s: Station) => currentPrice(s, grade) ?? (s.is_open ? Number.MAX_SAFE_INTEGER : Infinity);
    return [...stations].sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name, 'de') || a.id.localeCompare(b.id));
}
