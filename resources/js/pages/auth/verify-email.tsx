// Components
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function VerifyEmail({ status }: { status?: string }) {
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <AuthLayout
            title="E-Mail-Adresse bestätigen"
            description="Wir haben dir einen Link geschickt. Klicke darauf, um deine E-Mail-Adresse zu bestätigen."
        >
            <Head title="E-Mail-Adresse bestätigen" />

            {status === 'verification-link-sent' && (
                <div className="mb-6 rounded-lg bg-green-50 px-4 py-3 text-sm font-medium text-green-700 dark:bg-green-950 dark:text-green-300">
                    Wir haben dir einen neuen Bestätigungslink geschickt.
                </div>
            )}

            <form
                onSubmit={submit}
                className="space-y-6 text-center"
            >
                <Button
                    disabled={processing}
                    variant="secondary"
                >
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Link erneut senden
                </Button>

                <TextLink
                    href={route('logout')}
                    method="post"
                    className="mx-auto block text-sm"
                >
                    Abmelden
                </TextLink>
            </form>
        </AuthLayout>
    );
}
