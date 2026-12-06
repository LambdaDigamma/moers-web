import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

/** A URL slug from a title: lowercase letters, digits and single hyphens. */
export function slugify(title: string): string {
    return title
        .toLowerCase()
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss')
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 200)
        .replace(/-+$/g, '');
}

export default function CreatePage() {
    const { organisationAccess: access } = usePage<OrganisationAccessSharedData>().props;
    const organisation = access.organisation.slug;
    const { data, setData, post, processing, errors } = useForm({ title: '', slug: '' });
    const [slugEdited, setSlugEdited] = useState(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('organisations.pages.store', { organisation }));
    };

    return (
        <OrganisationTabPage>
            <Head title={`Neue Seite · ${access.organisation.name}`} />
            <Heading
                title="Neue Seite"
                description="Die Seite entsteht als Entwurf in Deutsch und Englisch. Ihre Blöcke fügst du danach hinzu."
            />
            <Card className="max-w-2xl">
                <CardContent>
                    <form
                        onSubmit={submit}
                        className="grid gap-6"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="title">Titel</Label>
                            <Input
                                id="title"
                                value={data.title}
                                maxLength={200}
                                autoFocus
                                required
                                onChange={(event) => {
                                    setData((current) => ({
                                        title: event.target.value,
                                        slug: slugEdited ? current.slug : slugify(event.target.value),
                                    }));
                                }}
                            />
                            <InputError message={errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="slug">URL-Kürzel</Label>
                            <Input
                                id="slug"
                                value={data.slug}
                                maxLength={200}
                                onChange={(event) => {
                                    setSlugEdited(true);
                                    setData('slug', event.target.value);
                                }}
                                className="font-mono"
                            />
                            <p className="text-muted-foreground text-xs">Kleinbuchstaben, Ziffern und Bindestriche. Entsteht aus dem Titel.</p>
                            <InputError message={errors.slug} />
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button
                                variant="outline"
                                asChild
                            >
                                <Link href={route('organisations.pages.index', { organisation })}>Abbrechen</Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                            >
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                Seite anlegen
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </OrganisationTabPage>
    );
}
