import { dateTimeFormat, dayDifference } from '@/lib/date';

export { dayDifference };

export const formatDate = (value: string | null, options: Intl.DateTimeFormatOptions) => {
    if (!value) {
        return null;
    }

    return dateTimeFormat(options).format(new Date(value));
};

export const formatRelativeDay = (value: string) => {
    const difference = dayDifference(value);

    if (difference === 0) {
        return 'Heute';
    }

    if (difference === 1) {
        return 'Morgen';
    }

    return formatShortDate(value);
};

const monthAbbreviations = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.'];

export const formatDayMonth = (value: string) => {
    const parts = dateTimeFormat({ day: 'numeric', month: 'numeric' }).formatToParts(new Date(value));
    const part = (type: Intl.DateTimeFormatPartTypes) => Number(parts.find((candidate) => candidate.type === type)?.value);

    return `${part('day')}. ${monthAbbreviations[part('month') - 1]}`;
};

const weekdayShort = (value: string) => formatDate(value, { weekday: 'short' })?.replace('.', '') ?? '';

export const formatShortDate = (value: string) => `${weekdayShort(value)}, ${formatDayMonth(value)}`;

export const formatDayChipLabel = (value: string) => `${weekdayShort(value)} ${formatDate(value, { day: 'numeric' })}.`;

export const formatWeekdayAbbreviation = (value: string) => weekdayShort(value).toUpperCase();

export const formatTime = (value: string) => formatDate(value, { hour: '2-digit', minute: '2-digit' }) ?? '';

export const formatPublishedAt = (value: string) => {
    const difference = dayDifference(value);

    if (difference === 0) {
        return `Heute, ${formatTime(value)}`;
    }

    if (difference === -1) {
        return 'Gestern';
    }

    return formatDayMonth(value);
};
