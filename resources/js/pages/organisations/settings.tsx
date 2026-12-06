import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface OrganisationSettings {
    name: string;
    slug: string;
    description: string;
    email: string | null;
    phone: string | null;
    website_url: string | null;
    street: string | null;
    postcode: string | null;
    city: string | null;
}

type SettingsForm = Omit<Record<keyof OrganisationSettings, string>, 'slug'>;

type TextField = Exclude<keyof SettingsForm, 'description'>;

const contactFields: { field: TextField; label: string; type?: string; autoComplete?: string }[] = [
    { field: 'email', label: 'E-Mail-Adresse', type: 'email', autoComplete: 'email' },
    { field: 'phone', label: 'Telefon', type: 'tel', autoComplete: 'tel' },
    { field: 'website_url', label: 'Website', type: 'url', autoComplete: 'url' },
    { field: 'street', label: 'Straße und Hausnummer', autoComplete: 'street-address' },
    { field: 'postcode', label: 'Postleitzahl', autoComplete: 'postal-code' },
    { field: 'city', label: 'Ort', autoComplete: 'address-level2' },
];

export default function Settings({ settings }: { settings: OrganisationSettings }) {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;

    const { data, setData, put, errors, processing } = useForm<SettingsForm>({
        name: settings.name,
        description: settings.description ?? '',
        email: settings.email ?? '',
        phone: settings.phone ?? '',
        website_url: settings.website_url ?? '',
        street: settings.street ?? '',
        postcode: settings.postcode ?? '',
        city: settings.city ?? '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('organisations.settings.update', { organisation: access.organisation.slug }), { preserveScroll: true });
    };

    return (
        <OrganisationTabPage>
            <Head title={`Einstellungen · ${access.organisation.name}`} />

            <Heading
                title="Einstellungen"
                description="Name, Beschreibung und Kontaktdaten deiner Organisation."
            />

            <form
                onSubmit={submit}
                className="flex max-w-3xl flex-col gap-6"
            >
                <Card>
                    <CardHeader>
                        <CardTitle>Allgemein</CardTitle>
                        <CardDescription>
                            Die Adresse der Organisation ist /organisations/{settings.slug} und kann nicht geändert werden.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(event) => setData('name', event.target.value)}
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="description">Beschreibung</Label>
                            <Textarea
                                id="description"
                                rows={6}
                                value={data.description}
                                onChange={(event) => setData('description', event.target.value)}
                            />
                            <InputError message={errors.description} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Kontakt</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-6 sm:grid-cols-2">
                        {contactFields.map(({ field, label, type, autoComplete }) => (
                            <div
                                key={field}
                                className="grid gap-2"
                            >
                                <Label htmlFor={field}>{label}</Label>
                                <Input
                                    id={field}
                                    type={type ?? 'text'}
                                    autoComplete={autoComplete}
                                    value={data[field]}
                                    onChange={(event) => setData(field, event.target.value)}
                                />
                                <InputError message={errors[field]} />
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                    >
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Speichern
                    </Button>
                </div>
            </form>
        </OrganisationTabPage>
    );
}
