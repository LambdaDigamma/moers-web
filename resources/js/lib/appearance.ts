export type Appearance = 'light' | 'dark' | 'system';

const subscribers = new Set<() => void>();
let systemThemeQuery: MediaQueryList | null = null;

export const getServerAppearance = (): Appearance => 'system';

export const getAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return getServerAppearance();
    }

    return (window.localStorage.getItem('appearance') as Appearance | null) || 'system';
};

const applyTheme = (appearance: Appearance) => {
    const isDark = appearance === 'dark' || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

    document.documentElement.classList.toggle('dark', isDark);
};

const handleSystemThemeChange = () => applyTheme(getAppearance());

export const subscribeToAppearance = (subscriber: () => void) => {
    subscribers.add(subscriber);

    return () => {
        subscribers.delete(subscriber);
    };
};

export const updateAppearance = (appearance: Appearance) => {
    if (typeof window === 'undefined') {
        return;
    }

    window.localStorage.setItem('appearance', appearance);
    document.cookie = `appearance=${appearance};path=/;max-age=31536000;SameSite=Lax`;
    applyTheme(appearance);

    subscribers.forEach((subscriber) => subscriber());
};

export function initializeTheme() {
    if (typeof window === 'undefined') {
        return;
    }

    updateAppearance(getAppearance());

    if (systemThemeQuery === null) {
        systemThemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
        systemThemeQuery.addEventListener('change', handleSystemThemeChange);
    }
}
