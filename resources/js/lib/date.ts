/**
 * Moers is the app's only place, so dates show in German and in the city's time zone, whatever
 * the visitor's browser or the server that renders the first page is set to.
 */
export const APP_LOCALE = 'de-DE';
export const APP_TIME_ZONE = 'Europe/Berlin';

function toDate(value: string | Date | null | undefined): Date | null {
    if (value == null) {
        return null;
    }

    const date = value instanceof Date ? value : new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/** A German formatter for moments, in Moers time. */
export function dateTimeFormat(options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat {
    return new Intl.DateTimeFormat(APP_LOCALE, { timeZone: APP_TIME_ZONE, ...options });
}

const dayKeyFormat = new Intl.DateTimeFormat('en-CA', { timeZone: APP_TIME_ZONE, year: 'numeric', month: '2-digit', day: '2-digit' });

/** The calendar day of the moment in Moers, such as `2026-12-08`. */
export function dayKey(value: string | Date): string {
    const date = toDate(value);

    return date == null ? '' : dayKeyFormat.format(date);
}

/** Whole days from the reference's day to the value's day in Moers: 0 today, 1 tomorrow, -1 yesterday. */
export function dayDifference(value: string | Date, reference: Date = new Date()): number {
    return Math.round((Date.parse(dayKey(value)) - Date.parse(dayKey(reference))) / 86_400_000);
}

const dateTimeInputFormat = dateTimeFormat({
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

/** The moment as the value of a `datetime-local` input in Moers time, such as `2026-12-08T16:00`; '' for none. */
export function toDateTimeInput(value: string | Date | null | undefined): string {
    const date = toDate(value);

    if (date == null) {
        return '';
    }

    const part = Object.fromEntries(dateTimeInputFormat.formatToParts(date).map(({ type, value }) => [type, value]));

    return `${part.year}-${part.month}-${part.day}T${part.hour}:${part.minute}`;
}

/** The moment a `datetime-local` value means in Moers time, as an ISO string; null for none. */
export function fromDateTimeInput(value: string): string | null {
    const wallClock = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value) ? Date.parse(`${value}:00Z`) : NaN;

    if (Number.isNaN(wallClock)) {
        return null;
    }

    const offsetAt = (moment: number) => Date.parse(`${toDateTimeInput(new Date(moment))}:00Z`) - moment;
    const firstGuess = wallClock - offsetAt(wallClock);

    return new Date(wallClock - offsetAt(firstGuess)).toISOString();
}

export function formatMonthYear(value: string | Date | null | undefined): string {
    const date = toDate(value);

    if (date == null) {
        return 'Ohne Termin';
    }

    return dateTimeFormat({ month: 'long', year: 'numeric' }).format(date);
}

export function formatDateTime(value: string | Date | null | undefined, options: Intl.DateTimeFormatOptions = {}): string | null {
    const date = toDate(value);

    if (date == null) {
        return null;
    }

    return dateTimeFormat(options).format(date);
}

type EventDateRangeOptions = {
    showTime?: boolean;
    isMultiDay?: boolean;
};

const hourFormat = dateTimeFormat({ hour: 'numeric', hourCycle: 'h23' });

/**
 * An event's dates, such as `8. Dez. 2026, 16:00–21:00 Uhr`. An event that ends by 6 in the
 * morning after the day it starts counts as one day, as a concert that runs past midnight.
 * An event that ends when it starts shows only its start.
 */
export function formatEventDateRange(
    start: string | Date | null | undefined,
    end: string | Date | null | undefined,
    options: EventDateRangeOptions = {},
): string | null {
    const startDate = toDate(start);
    const endDate = toDate(end);
    const { showTime = true, isMultiDay } = options;

    if (startDate == null) {
        return null;
    }

    const isEffectivelySameDay = (s: Date, e: Date) => {
        if (isMultiDay !== undefined) {
            return !isMultiDay;
        }

        const endHour = Number(hourFormat.formatToParts(e).find((part) => part.type === 'hour')?.value);

        return dayDifference(e, s) === 0 || (dayDifference(e, s) === 1 && endHour < 6);
    };

    const dateFormatter = dateTimeFormat({ day: 'numeric', month: 'short', year: 'numeric' });

    if (!showTime) {
        if (endDate == null || isEffectivelySameDay(startDate, endDate)) {
            return dateFormatter.format(startDate);
        }

        return `${dateFormatter.format(startDate)} – ${dateFormatter.format(endDate)}`;
    }

    const timeFormatter = dateTimeFormat({ hour: '2-digit', minute: '2-digit' });
    const dateTime = (date: Date) => `${dateFormatter.format(date)}, ${timeFormatter.format(date)}`;

    if (endDate == null || endDate.getTime() === startDate.getTime()) {
        return `${dateTime(startDate)} Uhr`;
    }

    if (isEffectivelySameDay(startDate, endDate)) {
        return `${dateTime(startDate)}–${timeFormatter.format(endDate)} Uhr`;
    }

    return `${dateTime(startDate)} – ${dateTime(endDate)} Uhr`;
}
