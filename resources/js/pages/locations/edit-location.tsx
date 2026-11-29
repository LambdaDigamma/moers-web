import { LocationForm } from '@/pages/locations/location-form';
import { type EditableLocation, type ReturnToEvent } from '@/types/location';

export default function EditLocation({
    location,
    backUrl,
    returnToEvent,
}: {
    location: EditableLocation;
    backUrl: string;
    returnToEvent: ReturnToEvent | null;
}) {
    return (
        <LocationForm
            mode="edit"
            location={location}
            backUrl={backUrl}
            returnToEvent={returnToEvent}
        />
    );
}
