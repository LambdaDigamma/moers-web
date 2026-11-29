import { LocationForm } from '@/pages/locations/location-form';
import { type ReturnToEvent } from '@/types/location';

export default function CreateLocation({ backUrl, returnToEvent }: { backUrl: string; returnToEvent: ReturnToEvent | null }) {
    return (
        <LocationForm
            mode="create"
            backUrl={backUrl}
            returnToEvent={returnToEvent}
        />
    );
}
