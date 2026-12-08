import { DefaultContainer } from '@/components/default-container';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { slugify } from '@/pages/organisations/pages/create';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, ReactNode, useState } from 'react';
import CreateOrganisationProps = Modules.Management.Data.CreateOrganisationProps;

const CreateOrganisation = ({ host }: CreateOrganisationProps) => {
    const { data, setData, post, processing, errors } = useForm({ name: '', slug: '' });
    const [slugEdited, setSlugEdited] = useState(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('organisations.store'), { preserveScroll: true });
    };

    return (
        <DefaultContainer className="flex flex-col gap-6 py-8 md:py-10">
            <Head title="Neue Organisation" />
            <Heading
                title="Neue Organisation"
                description="Für einen Verein, eine Initiative, eine Firma oder ein Geschäft. Die erste Inhaberin oder den ersten Inhaber lädst du danach ein."
            />
            <Card className="max-w-2xl">
                <CardContent>
                    <form
                        onSubmit={submit}
                        className="grid gap-6"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="organisation-name">Name</Label>
                            <Input
                                id="organisation-name"
                                value={data.name}
                                maxLength={255}
                                autoFocus
                                required
                                onChange={(event) =>
                                    setData((current) => ({
                                        name: event.target.value,
                                        slug: slugEdited ? current.slug : slugify(event.target.value),
                                    }))
                                }
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="organisation-slug">Adresse</Label>
                            <Input
                                id="organisation-slug"
                                value={data.slug}
                                maxLength={255}
                                required
                                aria-describedby="organisation-slug-hint"
                                onChange={(event) => {
                                    setSlugEdited(true);
                                    setData('slug', event.target.value);
                                }}
                                className="font-mono"
                            />
                            <p
                                id="organisation-slug-hint"
                                className="text-muted-foreground text-xs"
                            >
                                {host}/organisations/<span className="text-foreground font-medium">{data.slug || '…'}</span> · entsteht aus dem Namen
                                und lässt sich später nicht ändern.
                            </p>
                            <InputError message={errors.slug} />
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button
                                variant="outline"
                                asChild
                            >
                                <Link href={route('organisations.index')}>Abbrechen</Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                            >
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                Organisation anlegen
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </DefaultContainer>
    );
};

CreateOrganisation.layout = (page: ReactNode) => <AppLayout children={page} />;

export default CreateOrganisation;
