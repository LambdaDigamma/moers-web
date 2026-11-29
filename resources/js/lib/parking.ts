import type { ParkingArea } from '@/types/parking';

export const getParkingAvailability = (area: Pick<ParkingArea, 'capacity' | 'occupied' | 'state'>) => ({
    isOpen: area.state === 'open',
    freeSpaces: area.capacity === null || area.occupied === null ? null : Math.max(0, area.capacity - area.occupied),
    occupancyPercentage: area.capacity && area.occupied !== null ? Math.min(100, (area.occupied / area.capacity) * 100) : null,
});

export const isParkingAlmostFull = (occupancyPercentage: number | null) => occupancyPercentage !== null && occupancyPercentage > 90;
