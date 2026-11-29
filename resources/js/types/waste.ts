export type RubbishStreet = {
    id: number;
    name: string;
    street_addition: string | null;
};

export type RubbishPickupType = 'organic' | 'paper' | 'residual' | 'plastic' | 'cuttings';

export type RubbishPickup = {
    date: string;
    type: RubbishPickupType;
};
