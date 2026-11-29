import { getAppearance, getServerAppearance, subscribeToAppearance, updateAppearance } from '@/lib/appearance';
import { useSyncExternalStore } from 'react';

export { initializeTheme } from '@/lib/appearance';
export type { Appearance } from '@/lib/appearance';

export function useAppearance() {
    const appearance = useSyncExternalStore(subscribeToAppearance, getAppearance, getServerAppearance);

    return { appearance, updateAppearance } as const;
}
