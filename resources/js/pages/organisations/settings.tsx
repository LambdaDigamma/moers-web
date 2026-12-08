import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { OrganisationLogo } from '@/components/organisation-logo';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ImagePlus, LoaderCircle, Trash2 } from 'lucide-react';
import { type ChangeEvent, type FormEventHandler, useEffect, useState } from 'react';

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
    logo_url: string | null;
}

type SettingsForm = Omit<Record<Exclude<keyof OrganisationSettings, 'logo_url'>, string>, 'slug'> & {
    logo: File | null;
    remove_logo: boolean;
};

type TextField = Exclude<keyof SettingsForm, 'description' | 'logo' | 'remove_logo'>;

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

    const { data, setData, post, transform, errors, processing } = useForm<SettingsForm>({
        name: settings.name,
        description: settings.description ?? '',
        email: settings.email ?? '',
        phone: settings.phone ?? '',
        website_url: settings.website_url ?? '',
        street: settings.street ?? '',
        postcode: settings.postcode ?? '',
        city: settings.city ?? '',
        logo: null,
        remove_logo: false,
    });
    const [logoPreview, setLogoPreview] = useState(settings.logo_url);

    useEffect(() => setLogoPreview(settings.logo_url), [settings.logo_url]);

    transform((values) => ({ ...values, _method: 'put' }));

    const chooseLogo = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        if (file) {
            setLogoPreview(URL.createObjectURL(file));
            setData((current) => ({ ...current, logo: file, remove_logo: false }));
        }

        event.target.value = '';
    };

    const removeLogo = () => {
        setLogoPreview(null);
        setData((current) => ({ ...current, logo: null, remove_logo: true }));
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('organisations.settings.update', { organisation: access.organisation.slug }), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => setData((current) => ({ ...current, logo: null, remove_logo: false })),
        });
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
                        <CardTitle>Logo</CardTitle>
                        <CardDescription>
                            Erscheint auf der Seite der Organisation, in Listen und bei ihren Veranstaltungen. Ohne Logo zeigen wir die Initialen.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center gap-5">
                        <OrganisationLogo
                            name={data.name || settings.name}
                            logoPath={logoPreview}
                            className="size-20 rounded-xl text-3xl"
                        />
                        <div className="flex flex-col gap-2">
                            <input
                                id="organisation-logo"
                                type="file"
                                accept="image/*"
                                className="sr-only"
                                onChange={chooseLogo}
                            />
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                >
                                    <label
                                        htmlFor="organisation-logo"
                                        className="cursor-pointer"
                                    >
                                        <ImagePlus data-icon="inline-start" />
                                        {logoPreview ? 'Anderes Logo wählen' : 'Logo wählen'}
                                    </label>
                                </Button>
                                {logoPreview && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={removeLogo}
                                    >
                                        <Trash2 data-icon="inline-start" />
                                        Entfernen
                                    </Button>
                                )}
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Quadratisch, als PNG oder JPG, höchstens 5 MB. Wird beim Speichern übernommen.
                            </p>
                            <InputError message={errors.logo} />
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
