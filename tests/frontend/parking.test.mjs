import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getParkingAvailability, isParkingAlmostFull } from '../../resources/js/lib/parking.ts';

test('reports available spaces and an unrounded occupancy percentage', () => {
    assert.deepEqual(getParkingAvailability({ capacity: 150, occupied: 50, state: 'open' }), {
        isOpen: true,
        freeSpaces: 100,
        occupancyPercentage: (50 / 150) * 100,
    });
});

for (const [description, capacity, occupied] of [
    ['missing occupancy', 100, null],
    ['missing capacity', null, 20],
    ['missing both readings', null, null],
]) {
    test(`keeps availability unknown with ${description}`, () => {
        const availability = getParkingAvailability({ capacity, occupied, state: 'open' });

        assert.equal(availability.freeSpaces, null);
        assert.equal(availability.occupancyPercentage, null);
        assert.equal(isParkingAlmostFull(availability.occupancyPercentage), false);
    });
}

test('distinguishes an empty parking area from an unknown reading', () => {
    assert.deepEqual(getParkingAvailability({ capacity: 100, occupied: 0, state: 'open' }), {
        isOpen: true,
        freeSpaces: 100,
        occupancyPercentage: 0,
    });
});

test('does not divide by zero for an area with no spaces', () => {
    const availability = getParkingAvailability({ capacity: 0, occupied: 0, state: 'open' });

    assert.equal(availability.freeSpaces, 0);
    assert.equal(availability.occupancyPercentage, null);
    assert.equal(isParkingAlmostFull(availability.occupancyPercentage), false);
});

for (const occupied of [100, 120]) {
    test(`shows no free spaces and caps occupancy at 100 percent for ${occupied} of 100 occupied spaces`, () => {
        const availability = getParkingAvailability({ capacity: 100, occupied, state: 'open' });

        assert.equal(availability.freeSpaces, 0);
        assert.equal(availability.occupancyPercentage, 100);
        assert.equal(isParkingAlmostFull(availability.occupancyPercentage), true);
    });
}

for (const state of ['closed', 'unknown', null]) {
    test(`keeps the opening state separate from the last reading for ${state}`, () => {
        assert.deepEqual(getParkingAvailability({ capacity: 100, occupied: 20, state }), {
            isOpen: false,
            freeSpaces: 80,
            occupancyPercentage: 20,
        });
    });
}

test('warns only above 90 percent occupancy', () => {
    assert.equal(isParkingAlmostFull(89.9), false);
    assert.equal(isParkingAlmostFull(90), false);
    assert.equal(isParkingAlmostFull(90.1), true);
});

test('leaves percentage rounding to the view', () => {
    const { occupancyPercentage } = getParkingAvailability({ capacity: 250, occupied: 226, state: 'open' });

    assert.equal(occupancyPercentage, 90.4);
    assert.equal(isParkingAlmostFull(occupancyPercentage), true);
    assert.equal(isParkingAlmostFull(Math.round(occupancyPercentage)), false);
});
