import { createContext, useContext } from 'react';

/** An item a relationship field can pick: a feed, a page or a post. */
export interface PickerItem {
    id: string;
    title: string;
    published?: boolean;
    resource?: string;
}

/** A row of a replicator field, as the editor holds it. */
export type ReplicatorRow = { id: string; type: string; enabled: boolean } & Record<string, unknown>;

/** What every field of the content editor needs besides its own value. */
export interface ContentEditorContextValue {
    /** The organisation's slug, for the asset and post endpoints. */
    organisation: string;
    site: string;
    /** Every item of the resources small enough to list, such as feeds and pages. */
    options: Record<string, PickerItem[]>;
    /** Validation errors by path (`blocks.2.title`). */
    errors: Record<string, string>;
    disabled: boolean;
}

export const ContentEditorContext = createContext<ContentEditorContextValue>({
    organisation: '',
    site: 'de',
    options: {},
    errors: {},
    disabled: false,
});

export function useContentEditor(): ContentEditorContextValue {
    return useContext(ContentEditorContext);
}

/** Whether any error sits at the path or below it. */
export function hasErrorsBelow(errors: Record<string, string>, path: string): boolean {
    return Object.keys(errors).some((key) => key === path || key.startsWith(`${path}.`));
}

function isEmpty(value: unknown): boolean {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

function matches(value: unknown, condition: string | number | boolean): boolean {
    if (condition === 'empty') {
        return isEmpty(value);
    }

    if (condition === 'not empty') {
        return !isEmpty(value);
    }

    const expected = condition === 'true' ? true : condition === 'false' ? false : condition;

    if (typeof expected === 'boolean') {
        return value === expected;
    }

    if ((typeof value === 'number' || typeof value === 'string') && value !== '' && !Number.isNaN(Number(value)) && !Number.isNaN(Number(expected))) {
        return Number(value) === Number(expected);
    }

    return (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') && String(value) === String(expected);
}

/**
 * Whether the field's `if` and `unless` conditions show it next to the given values, as the
 * server decides it (FieldConditions): all of `if` must hold, not all of `unless`.
 */
export function isFieldVisible(field: Modules.Content.Data.FieldData, values: Record<string, unknown>): boolean {
    const holds = (conditions: Record<string, string | number | boolean>) =>
        Object.entries(conditions).every(([handle, condition]) => matches(values[handle], condition));

    if (field.if && !holds(field.if)) {
        return false;
    }

    return !(field.unless && holds(field.unless));
}

/** A new row id the server accepts (`^[a-zA-Z0-9_-]{1,100}$`) and that is unique in practice. */
export function newRowId(type: string): string {
    const random = Math.random().toString(36).slice(2, 10);

    return `${type.replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 60)}-${Date.now().toString(36)}${random}`;
}

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

/** A JSON request to the organisation's content endpoints, with the session's CSRF token. */
export async function contentRequest<T>(url: string, init: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(init.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
            ...init.headers,
        },
    });

    if (!response.ok) {
        const payload = await response.json().catch(() => null);
        const firstError = payload?.errors ? (Object.values(payload.errors)[0] as string[] | undefined)?.[0] : undefined;

        throw new Error(firstError ?? payload?.message ?? 'Das hat nicht geklappt. Versuche es noch einmal.');
    }

    return response.status === 204 ? (undefined as T) : response.json();
}
