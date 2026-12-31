import { type Grade, type Station, currentPrice, displayPrice, formatPrice, grades, sortByPrice } from '@/lib/fuel';
import { cn } from '@/lib/utils';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { useDebounce } from 'use-debounce';

interface Coordinate {
    latitude: number;
    longitude: number;
}

interface Annotation {
    coordinate: Coordinate;
    displayPriority: number;
    selected: boolean;
}

interface CityMap {
    addAnnotations: (annotations: Annotation[]) => void;
    showItems: (annotations: Annotation[], options: { animate: boolean; padding: object }) => void;
    setCenterAnimated: (coordinate: Coordinate, animated: boolean) => void;
    addEventListener: (name: 'select', handler: (event: { annotation?: Annotation }) => void) => void;
    destroy: () => void;
}

interface MapKit {
    init: (options: { authorizationCallback: (done: (token: string) => void) => void; language: string }) => void;
    addEventListener: (name: 'error', handler: () => void) => void;
    removeEventListener: (name: 'error', handler: () => void) => void;
    Map: new (container: HTMLElement, options: object) => CityMap;
    Annotation: new (coordinate: Coordinate, factory: () => HTMLElement, options: object) => Annotation;
    Coordinate: new (lat: number, lng: number) => Coordinate;
    CoordinateRegion: new (center: Coordinate, span: object) => object;
    CoordinateSpan: new (lat: number, lng: number) => object;
    Padding: new (top: number, right: number, bottom: number, left: number) => object;
}

declare global {
    interface Window {
        mapkit?: MapKit;
    }
}

let library: Promise<MapKit> | undefined;
let currentToken = '';
function loadMapKit(token: string): Promise<MapKit> {
    currentToken = token;
    if (!library) {
        library = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.apple-mapkit.com/mk/5.x.x/mapkit.js';
            script.async = true;
            script.onload = () => {
                if (!window.mapkit) return reject();
                window.mapkit.init({ authorizationCallback: (done) => done(currentToken), language: 'de' });
                resolve(window.mapkit);
            };
            script.onerror = () => {
                library = undefined;
                reject();
            };
            document.head.appendChild(script);
        });
    }
    return library;
}

interface Marker {
    station: Station;
    annotation: Annotation;
    element: HTMLButtonElement;
}

function updatePrices(markers: Marker[], grade: Grade, selection: string) {
    const cheapest = sortByPrice(
        markers.map(({ station }) => station),
        grade,
    );
    for (const { station, annotation, element } of markers) {
        const active = station.id === selection;
        const price = currentPrice(station, grade);
        element.textContent = station.is_open ? displayPrice(price) : 'Zu';
        element.setAttribute('aria-pressed', String(active));
        element.setAttribute(
            'aria-label',
            [station.name, grades[grade], price ? formatPrice(price) + ' €/l' : station.is_open ? 'Kein Preis' : 'Geschlossen'].join(', '),
        );
        element.className = cn(
            'relative cursor-pointer rounded-lg border px-2 py-1 font-sans text-sm font-bold tabular-nums shadow-md outline-offset-4 after:absolute after:top-full after:left-1/2 after:-translate-x-1/2 after:border-x-[5px] after:border-t-[6px] after:border-x-transparent',
            active
                ? 'border-graphit-900 bg-graphit-900 ring-accent-400 after:border-t-graphit-900 text-white ring-2'
                : 'border-graphit-300 text-graphit-900 hover:bg-accent-50 bg-white after:border-t-white',
            !price && !active && 'text-graphit-500',
        );
        annotation.displayPriority = active ? 1000 : 900 - cheapest.indexOf(station);
        annotation.selected = active;
    }
}

interface Props {
    token: string;
    stations: Station[];
    grade: Grade;
    selection: string;
    onSelect: (id: string) => void;
    onUnavailable: () => void;
}

export function PriceMap({ token, stations, grade, selection, onSelect, onUnavailable }: Props) {
    const frame = useRef<HTMLDivElement>(null);
    const container = useRef<HTMLDivElement>(null);
    const markers = useRef<Marker[]>([]);
    const view = useRef<CityMap | null>(null);
    const [frameSize, setFrameSize] = useState<{ width: number; height: number }>();
    const [size] = useDebounce(frameSize, 150);
    const [ready, setReady] = useState(false);
    const selectStation = useEffectEvent((id: string) => {
        if (selection !== id) onSelect(id);
    });
    const unavailable = useEffectEvent(onUnavailable);
    const renderInitialPrices = useEffectEvent(() => updatePrices(markers.current, grade, selection));

    // MapKit can lose its tiles when resized. Give each map a fixed canvas until the layout settles.
    useEffect(() => {
        if (!frame.current) return;
        const observer = new ResizeObserver(([entry]) => {
            const { width, height } = entry.contentRect;
            if (width && height) setFrameSize({ width, height });
        });
        observer.observe(frame.current);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (!size) return;
        let cancelled = false;
        let kit: MapKit | undefined;
        const fail = () => {
            if (!cancelled) unavailable();
        };
        const timeout = window.setTimeout(fail, 15000);
        loadMapKit(token)
            .then((mk) => {
                if (cancelled || !container.current) return;
                kit = mk;
                mk.addEventListener('error', fail);
                const map = new mk.Map(container.current, {
                    region: new mk.CoordinateRegion(new mk.Coordinate(51.4516, 6.6261), new mk.CoordinateSpan(0.13, 0.16)),
                    showsMapTypeControl: false,
                    showsZoomControl: true,
                    showsPointsOfInterest: false,
                    isRotationEnabled: false,
                });
                view.current = map;
                markers.current = stations.map((station) => {
                    const element = document.createElement('button');
                    element.type = 'button';
                    element.onclick = () => selectStation(station.id);
                    const annotation = new mk.Annotation(new mk.Coordinate(station.latitude, station.longitude), () => element, {
                        title: station.name,
                        calloutEnabled: false,
                        animates: false,
                        size: { width: 60, height: 32 },
                        collisionMode: 'rectangle',
                    });
                    return { station, annotation, element };
                });
                const all = markers.current.map((marker) => marker.annotation);
                renderInitialPrices();
                map.addAnnotations(all);
                if (all.length > 1) map.showItems(all, { animate: false, padding: new mk.Padding(52, 48, 52, 48) });
                map.addEventListener('select', (event) => {
                    const marker = markers.current.find((entry) => entry.annotation === event.annotation);
                    if (marker) selectStation(marker.station.id);
                });
                window.clearTimeout(timeout);
                setReady(true);
            })
            .catch(fail);
        return () => {
            cancelled = true;
            window.clearTimeout(timeout);
            kit?.removeEventListener('error', fail);
            view.current?.destroy();
            view.current = null;
            markers.current = [];
        };
    }, [token, stations, size]);

    useEffect(() => {
        updatePrices(markers.current, grade, selection);
    }, [grade, selection]);

    useEffect(() => {
        const marker = markers.current.find((item) => item.station.id === selection);
        if (!marker || !container.current) return;
        const bounds = container.current.getBoundingClientRect();
        const pin = marker.element.getBoundingClientRect();
        if (!pin.width || pin.left < bounds.left || pin.right > bounds.right || pin.top < bounds.top || pin.bottom > bounds.bottom) {
            view.current?.setCenterAnimated(marker.annotation.coordinate, true);
        }
    }, [selection]);

    return (
        <div
            ref={frame}
            className="bg-muted relative h-80 overflow-hidden sm:h-96 lg:h-full"
            role="region"
            aria-label="Interaktive Preiskarte für Moers"
        >
            {!ready && (
                <div
                    role="status"
                    className="text-muted-foreground absolute inset-0 grid animate-pulse place-items-center text-sm"
                >
                    Karte wird geladen …
                </div>
            )}
            {size && (
                <div
                    key={size.width + 'x' + size.height}
                    className="absolute top-0 left-0"
                    style={size}
                    ref={container}
                />
            )}
        </div>
    );
}
