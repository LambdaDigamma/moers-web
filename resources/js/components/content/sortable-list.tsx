import {
    type Announcements,
    closestCenter,
    DndContext,
    type DragEndEvent,
    type KeyboardCoordinateGetter,
    KeyboardSensor,
    PointerSensor,
    type ScreenReaderInstructions,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import { arrayMove, SortableContext, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical } from 'lucide-react';
import { type ButtonHTMLAttributes, type CSSProperties, type ReactNode } from 'react';

const instructions: ScreenReaderInstructions = {
    draggable:
        'Zum Verschieben Leertaste oder Eingabetaste drücken. Mit den Pfeiltasten verschieben, mit Leertaste oder Eingabetaste ablegen, mit Escape abbrechen.',
};

function announcements(label: (id: string) => string, position: (id: string) => number): Announcements {
    return {
        onDragStart: ({ active }) => `${label(String(active.id))} aufgenommen.`,
        onDragOver: ({ active, over }) => (over ? `${label(String(active.id))} ist jetzt an Position ${position(String(over.id)) + 1}.` : undefined),
        onDragEnd: ({ active, over }) =>
            over ? `${label(String(active.id))} an Position ${position(String(over.id)) + 1} abgelegt.` : `${label(String(active.id))} abgelegt.`,
        onDragCancel: ({ active }) => `Verschieben abgebrochen. ${label(String(active.id))} bleibt an seinem Platz.`,
    };
}

/**
 * Where an arrow key moves the picked-up item: onto the centre of the item before or after the one
 * it is over, so the neighbour wins the collision whatever its height. Measuring the distance
 * instead would skip past a tall open item or never leave it.
 */
function neighbourCoordinates(
    ids: string[],
    ...[event, { context, currentCoordinates }]: Parameters<KeyboardCoordinateGetter>
): ReturnType<KeyboardCoordinateGetter> {
    const step = { ArrowUp: -1, ArrowDown: 1 }[event.code];

    if (step === undefined) {
        return undefined;
    }

    event.preventDefault();

    const { active, over, collisionRect, droppableRects } = context;
    const target = ids[ids.indexOf(String(over?.id ?? active?.id)) + step];
    const rect = target === undefined ? undefined : droppableRects.get(target);

    if (!rect || !collisionRect) {
        return currentCoordinates;
    }

    return {
        x: currentCoordinates.x,
        y: currentCoordinates.y + rect.top + rect.height / 2 - (collisionRect.top + collisionRect.height / 2),
    };
}

/** What an item needs to be dragged: its handle's props and the styles of its moving element. */
export interface SortableItemProps {
    /** Spread on the element that moves. */
    containerProps: { ref: (element: HTMLElement | null) => void; style: CSSProperties };
    /** Spread on the grip button; dragging starts there, with the mouse, touch or keyboard. */
    handleProps: ButtonHTMLAttributes<HTMLButtonElement> & { ref: (element: HTMLElement | null) => void };
    isDragging: boolean;
}

function SortableItem({ id, disabled, children }: { id: string; disabled: boolean; children: (props: SortableItemProps) => ReactNode }) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id, disabled });

    return children({
        containerProps: {
            ref: setNodeRef,
            style: { transform: CSS.Translate.toString(transform), transition, position: 'relative', zIndex: isDragging ? 10 : undefined },
        },
        handleProps: { ...attributes, ...listeners, ref: setActivatorNodeRef },
        isDragging,
    });
}

/**
 * A vertical list whose items are reordered by dragging their grip, with the mouse, by touch or
 * with the keyboard (Space to pick up, arrows to move, Space to drop, Escape to cancel), told to
 * screen readers in German.
 */
export function SortableList<T>({
    items,
    idOf,
    labelOf,
    onReorder,
    disabled = false,
    children,
}: {
    items: T[];
    idOf: (item: T) => string;
    /** How an item is named to screen readers while it moves. */
    labelOf: (item: T) => string;
    onReorder: (items: T[]) => void;
    disabled?: boolean;
    children: (item: T, index: number, sortable: SortableItemProps) => ReactNode;
}) {
    const ids = items.map(idOf);
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: (event, args) => neighbourCoordinates(ids, event, args) }),
    );
    const position = (id: string) => ids.indexOf(id);
    const label = (id: string) => {
        const item = items[position(id)];

        return item === undefined ? 'Eintrag' : labelOf(item);
    };

    const dragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) {
            return;
        }

        onReorder(arrayMove(items, position(String(active.id)), position(String(over.id))));
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragEnd={dragEnd}
            accessibility={{ announcements: announcements(label, position), screenReaderInstructions: instructions }}
        >
            <SortableContext
                items={ids}
                strategy={verticalListSortingStrategy}
                disabled={disabled}
            >
                {items.map((item, index) => (
                    <SortableItem
                        key={ids[index]}
                        id={ids[index]}
                        disabled={disabled}
                    >
                        {(sortable) => children(item, index, sortable)}
                    </SortableItem>
                ))}
            </SortableContext>
        </DndContext>
    );
}

/** The grip an item is dragged by. */
export function DragHandle({ label, ...props }: SortableItemProps['handleProps'] & { label: string }) {
    return (
        <button
            type="button"
            className="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 -ml-1 flex size-7 shrink-0 cursor-grab touch-none items-center justify-center rounded-md outline-none focus-visible:ring-[3px] active:cursor-grabbing disabled:cursor-default disabled:opacity-40"
            aria-label={label}
            {...props}
        >
            <GripVertical className="size-4" />
        </button>
    );
}
