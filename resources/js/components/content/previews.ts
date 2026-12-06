import { type PickerItem, type ReplicatorRow } from '@/components/content/editor-context';

/** What a collapsed row shows of itself: a line of text and a few thumbnails. */
export interface RowPreview {
    text: string;
    images: { url: string; alt: string }[];
}

type FieldMeta = Record<string, { meta?: Record<string, unknown> } | undefined>;

const TEXT_LIMIT = 150;
const IMAGE_LIMIT = 2;

/** The plain text of a rich text document, with blocks separated by spaces. */
export function plainText(node: unknown): string {
    if (!node || typeof node !== 'object') {
        return '';
    }

    const { text, content } = node as { text?: unknown; content?: unknown };

    if (typeof text === 'string') {
        return text;
    }

    if (!Array.isArray(content)) {
        return '';
    }

    const inline = content.every((child) => child && typeof child === 'object' && 'text' in child);

    return content
        .map(plainText)
        .filter((part) => part !== '')
        .join(inline ? '' : ' ');
}

function truncate(text: string): string {
    const collapsed = text.replace(/\s+/g, ' ').trim();

    return collapsed.length > TEXT_LIMIT ? `${collapsed.slice(0, TEXT_LIMIT - 1)}…` : collapsed;
}

function titlesOf(ids: string[], items: PickerItem[]): string {
    const byId = new Map(items.map((item) => [item.id, item.title]));

    return ids
        .map((id) => byId.get(id))
        .filter((title): title is string => typeof title === 'string' && title !== '')
        .join(', ');
}

function idsOf(value: unknown): string[] {
    if (typeof value === 'string' && value !== '') {
        return [value];
    }

    return Array.isArray(value) ? value.filter((id): id is string => typeof id === 'string') : [];
}

/** One field's share of the preview, by its fieldtype, or nothing when it says nothing. */
function fieldPreview(
    field: Modules.Content.Data.FieldData,
    value: unknown,
    meta: Record<string, unknown> | undefined,
    options: Record<string, PickerItem[]>,
): string {
    switch (field.type) {
        case 'text':
        case 'textarea':
        case 'slug':
            return typeof value === 'string' ? value : '';
        case 'integer':
            return typeof value === 'number' ? `${field.display}: ${value}` : '';
        case 'toggle':
            return '';
        case 'select': {
            const labels = (field.config.options ?? {}) as Record<string, string>;

            return typeof value === 'string' ? (labels[value] ?? value) : '';
        }
        case 'bard':
            return plainText(value);
        case 'entries': {
            const listed = ((field.config.collections ?? []) as string[]).flatMap((resource) => options[resource] ?? []);

            return titlesOf(idsOf(value), [...((meta?.items ?? []) as PickerItem[]), ...listed]);
        }
        case 'link': {
            const item = meta?.item as PickerItem | null | undefined;

            if (typeof value !== 'string' || value === '') {
                return '';
            }

            return item && value.endsWith(`::${item.id}`) ? item.title : value.includes('::') ? '' : value;
        }
        case 'replicator':
            return Array.isArray(value) && value.length > 0 ? `${field.display}: ${value.length}` : '';
        default:
            return '';
    }
}

/**
 * The preview of a collapsed row: the texts of its fields joined by " · ", cut at 150
 * characters, and the thumbnails of up to two of its images, as the server described them.
 */
export function rowPreview(
    row: ReplicatorRow,
    set: Modules.Content.Data.SetData | undefined,
    meta: FieldMeta | undefined,
    options: Record<string, PickerItem[]>,
): RowPreview {
    if (!set) {
        return { text: '', images: [] };
    }

    const texts: string[] = [];
    const images: RowPreview['images'] = [];

    for (const field of set.fields) {
        const fieldMeta = meta?.[field.handle]?.meta;

        if (field.type === 'assets') {
            for (const asset of (fieldMeta?.assets ?? []) as Modules.Content.Data.AssetData[]) {
                if (idsOf(row[field.handle]).includes(asset.path) && images.length < IMAGE_LIMIT) {
                    images.push({ url: asset.previewUrl, alt: asset.alt ?? '' });
                }
            }

            continue;
        }

        const text = fieldPreview(field, row[field.handle], fieldMeta, options).trim();

        if (text !== '') {
            texts.push(text);
        }
    }

    return { text: truncate(texts.join(' · ')), images };
}
