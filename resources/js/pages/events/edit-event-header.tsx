import { DetailHeader } from '@/components/detail-header';
import { Button } from '@/components/ui/button';
import { EditEventNavigation } from '@/pages/events/edit-event-navigation';
import { Link, usePage } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import Event = Modules.Events.Data.Event;

const EditEventHeader = () => {
    const event = usePage().props.event as Event;

    return (
        <DetailHeader
            content={
                <div className="space-y-1">
                    <p className="text-muted-foreground text-sm">Veranstaltung bearbeiten</p>
                    <h1 className="font-display tracking-heading text-foreground truncate text-2xl font-semibold">{event.name}</h1>
                </div>
            }
            actions={
                event.publishedAt ? (
                    <Button
                        asChild
                        variant="outline"
                    >
                        <Link href={route('events.show', [event.id])}>
                            <ExternalLink className="size-4" />
                            Ansehen
                        </Link>
                    </Button>
                ) : null
            }
            navigation={<EditEventNavigation />}
        />
    );
};

export { EditEventHeader };
