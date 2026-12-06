import { type RefObject, useEffect, useState } from 'react';

/** The element's current width in pixels, kept up to date as it resizes; 0 until measured. */
export function useElementWidth(ref: RefObject<HTMLElement | null>): number {
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        observer.observe(element);

        return () => observer.disconnect();
    }, [ref]);

    return width;
}
