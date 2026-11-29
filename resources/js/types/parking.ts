export type ParkingArea = {
    id: number;
    name: string;
    slug: string;
    capacity: number | null;
    occupied: number | null;
    state: string | null;
};

export type ParkingAreaSummary = ParkingArea & {
    updated_at: string | null;
};
