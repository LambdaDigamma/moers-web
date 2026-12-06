import { contentRequest, useContentEditor } from '@/components/content/editor-context';
import { type DragEvent, useRef, useState } from 'react';

type AssetData = Modules.Content.Data.AssetData;

/** The image types the server stores; others are refused before uploading. */
export const ACCEPTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

/** An upload in progress, or one that failed and says why. */
export interface PendingUpload {
    id: string;
    name: string;
    error: string | null;
}

function carriesFiles(event: DragEvent): boolean {
    return Array.from(event.dataTransfer?.types ?? []).includes('Files');
}

/**
 * Files dropped on an element: whether files are dragged over it right now, and the props that
 * make it a drop target. Other drags, such as reordering, pass through untouched.
 */
export function useFileDrop(onFiles: (files: File[]) => void, disabled = false) {
    const [dragging, setDragging] = useState(false);
    const depth = useRef(0);

    const props = {
        onDragEnter: (event: DragEvent) => {
            if (disabled || !carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            depth.current += 1;
            setDragging(true);
        },
        onDragOver: (event: DragEvent) => {
            if (!disabled && carriesFiles(event)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'copy';
            }
        },
        onDragLeave: (event: DragEvent) => {
            if (disabled || !carriesFiles(event)) {
                return;
            }

            depth.current = Math.max(0, depth.current - 1);

            if (depth.current === 0) {
                setDragging(false);
            }
        },
        onDrop: (event: DragEvent) => {
            if (disabled || !carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            depth.current = 0;
            setDragging(false);
            onFiles(Array.from(event.dataTransfer.files));
        },
    };

    return { dragging, props };
}

/**
 * Uploads images to one of the organisation's asset containers, all at once, and lists those
 * still running or failed. Each stored asset is handed to `onUploaded` as soon as it arrives.
 */
export function useAssetUploads(container: string, onUploaded: (asset: AssetData) => void) {
    const { organisation } = useContentEditor();
    const [pending, setPending] = useState<PendingUpload[]>([]);
    const uploaded = useRef(onUploaded);
    uploaded.current = onUploaded;

    const fail = (id: string, error: string) => setPending((current) => current.map((upload) => (upload.id === id ? { ...upload, error } : upload)));

    const upload = (files: File[]) => {
        for (const file of files) {
            const id = `${file.name}-${crypto.randomUUID()}`;
            setPending((current) => [...current, { id, name: file.name, error: null }]);

            if (!ACCEPTED_IMAGE_TYPES.includes(file.type)) {
                fail(id, 'Nur JPEG-, PNG-, WebP- und GIF-Bilder.');
                continue;
            }

            const body = new FormData();
            body.append('file', file);

            contentRequest<AssetData>(route('organisations.assets.store', { organisation, container }), { method: 'POST', body })
                .then((asset) => {
                    setPending((current) => current.filter((other) => other.id !== id));
                    uploaded.current(asset);
                })
                .catch((exception: unknown) => fail(id, exception instanceof Error ? exception.message : 'Das Hochladen hat nicht geklappt.'));
        }
    };

    const dismiss = (id: string) => setPending((current) => current.filter((upload) => upload.id !== id));

    return { pending, upload, dismiss };
}
