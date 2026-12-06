import { useEffect, useRef } from 'react';

/**
 * Calls `save` on Cmd/Ctrl+S and Cmd/Ctrl+Enter anywhere on the page, also inside text fields
 * and the rich text editor, instead of the browser's own "save page".
 */
export function useSaveShortcut(save: () => void, enabled = true): void {
    const latest = useRef(save);
    latest.current = save;

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const keyDown = (event: KeyboardEvent) => {
            if (!(event.metaKey || event.ctrlKey) || event.altKey || event.shiftKey) {
                return;
            }

            if (event.key.toLowerCase() === 's' || event.key === 'Enter') {
                event.preventDefault();
                latest.current();
            }
        };

        window.addEventListener('keydown', keyDown);

        return () => window.removeEventListener('keydown', keyDown);
    }, [enabled]);
}
