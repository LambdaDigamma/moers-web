import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';

export const UNSAVED_CHANGES_MESSAGE = 'Du hast ungespeicherte Änderungen. Wenn du die Seite verlässt, gehen sie verloren.';

/**
 * Asks before leaving while there are unsaved changes: on closing or reloading the tab and on
 * every Inertia page visit. Requests that send the form (saving, publishing) are not visits away
 * and pass. `allowNextVisit` lets one deliberate visit, such as a reload, pass without asking.
 */
export function useDirtyGuard(dirty: boolean): { allowNextVisit: () => void } {
    const allowed = useRef(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const beforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        const removeBefore = router.on('before', (event) => {
            if (event.detail.visit.method !== 'get') {
                return;
            }

            if (allowed.current) {
                allowed.current = false;

                return;
            }

            if (!window.confirm(UNSAVED_CHANGES_MESSAGE)) {
                event.preventDefault();
            }
        });

        window.addEventListener('beforeunload', beforeUnload);

        return () => {
            window.removeEventListener('beforeunload', beforeUnload);
            removeBefore();
        };
    }, [dirty]);

    const allowNextVisit = useCallback(() => {
        allowed.current = true;
    }, []);

    return { allowNextVisit };
}
