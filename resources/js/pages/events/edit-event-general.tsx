import { DefaultContainer } from '@/components/default-container';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { fromDateTimeInput, toDateTimeInput } from '@/lib/date';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, ReactNode } from 'react';
import EditEventLayout from './edit-event-layout';
import Event = Modules.Events.Data.Event;

const EditEventGeneral = ({ event }: { event: Event }) => {
    const { data, setData, transform, put, errors, processing, recentlySuccessful } = useForm({
        name: event.name,
        description: event.description ?? '',
        start_date: toDateTimeInput(event.startDate),
        end_date: toDateTimeInput(event.endDate),
    });

    transform((values) => ({
        ...values,
        description: values.description.trim() === '' ? null : values.description,
        start_date: fromDateTimeInput(values.start_date),
        end_date: fromDateTimeInput(values.end_date),
    }));

    const submit: FormEventHandler = (formEvent) => {
        formEvent.preventDefault();
        put(route('events.update', [event.id]), { preserveScroll: true });
    };

    return (
        <>
            <Head title={`${event.name} bearbeiten`} />
            <DefaultContainer className="py-8">
                <form
                    onSubmit={submit}
                    className="flex max-w-3xl flex-col gap-6"
                >
                    <Card>
                        <CardHeader>
                            <CardTitle>Allgemein</CardTitle>
                            <CardDescription>Name und Beschreibung erscheinen in der Veranstaltungsliste und auf der Detailseite.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="event-name">Name</Label>
                                <Input
                                    id="event-name"
                                    value={data.name}
                                    onChange={(changeEvent) => setData('name', changeEvent.target.value)}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="event-description">Beschreibung</Label>
                                <Textarea
                                    id="event-description"
                                    rows={6}
                                    maxLength={1000}
                                    value={data.description}
                                    onChange={(changeEvent) => setData('description', changeEvent.target.value)}
                                />
                                <InputError message={errors.description} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Termin</CardTitle>
                            <CardDescription>
                                Zeiten in Moerser Ortszeit. Ohne Beginn erscheint die Veranstaltung unter „Ohne Termin“.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-6 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="event-start">Beginn</Label>
                                <Input
                                    id="event-start"
                                    type="datetime-local"
                                    value={data.start_date}
                                    onChange={(changeEvent) => setData('start_date', changeEvent.target.value)}
                                />
                                <InputError message={errors.start_date} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="event-end">Ende</Label>
                                <Input
                                    id="event-end"
                                    type="datetime-local"
                                    min={data.start_date || undefined}
                                    value={data.end_date}
                                    onChange={(changeEvent) => setData('end_date', changeEvent.target.value)}
                                />
                                <InputError message={errors.end_date} />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex items-center gap-4">
                        <Button
                            type="submit"
                            disabled={processing}
                        >
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Speichern
                        </Button>
                        {recentlySuccessful && <p className="text-muted-foreground text-sm">Gespeichert.</p>}
                    </div>
                </form>
            </DefaultContainer>
        </>
    );
};

EditEventGeneral.layout = (page: ReactNode) => (
    <AppLayout>
        <EditEventLayout>{page}</EditEventLayout>
    </AppLayout>
);

export default EditEventGeneral;
