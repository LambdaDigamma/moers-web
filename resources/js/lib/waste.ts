import type { RubbishPickupType } from '@/types/waste';

type RubbishPickupMeta = {
    label: string;
    calendarLabel?: string;
    badgeClassName: string;
    dotClassName: string;
};

export const rubbishPickupMeta: Record<RubbishPickupType, RubbishPickupMeta> = {
    residual: {
        label: 'Restmüll',
        badgeClassName: 'bg-waste-residual text-background',
        dotClassName: 'bg-waste-residual',
    },
    organic: {
        label: 'Bioabfall',
        calendarLabel: 'Biotonne',
        badgeClassName: 'bg-waste-organic/10 text-waste-organic',
        dotClassName: 'bg-waste-organic',
    },
    paper: {
        label: 'Papier',
        badgeClassName: 'bg-waste-paper/10 text-waste-paper',
        dotClassName: 'bg-waste-paper',
    },
    plastic: {
        label: 'Gelber Sack',
        badgeClassName: 'bg-waste-plastic/20 text-foreground',
        dotClassName: 'bg-waste-plastic',
    },
    cuttings: {
        label: 'Grünschnitt',
        badgeClassName: 'bg-waste-cuttings/10 text-waste-cuttings',
        dotClassName: 'bg-waste-cuttings',
    },
};
