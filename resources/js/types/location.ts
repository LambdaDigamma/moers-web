export type ReturnToEvent = {
    id: number;
    name: string;
};

export type EditableLocation = {
    id: number;
    name: string;
    lat: number;
    lng: number;
    street_name: string | null;
    street_number: string | null;
    address_addition: string | null;
    postalcode: string | null;
    postal_town: string | null;
    country_code: string | null;
    tags: string;
    url: string | null;
    phone: string | null;
    media_collections: {
        header?: App.Data.MediaData[];
    };
};
