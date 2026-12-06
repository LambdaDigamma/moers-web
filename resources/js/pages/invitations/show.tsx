import { DefaultContainer } from '@/components/default-container';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type OrganisationRoleOption } from '@/types/organisation-access';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface InvitationProps {
    token: string;
    invitation: {
        organisationName: string;
        role: OrganisationRoleOption;
        email: string;
        expiresAt: string;
        status: 'pending' | 'expired' | 'accepted';
    };
    signedInEmail: string | null;
    isForSignedInUser: boolean;
    signedInEmailVerified: boolean;
}

const dateTimeFormatter = new Intl.DateTimeFormat('de-DE', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Berlin' });

export default function InvitationPage({ token, invitation, signedInEmail, isForSignedInUser, signedInEmailVerified }: InvitationProps) {
    const form = useForm({});

    const accept: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('invitations.accept', { token }));
    };

    return (
        <AppLayout>
            <Head title={`Einladung zu ${invitation.organisationName}`} />

            <DefaultContainer className="flex justify-center py-12">
                <Card className="w-full max-w-lg">
                    <CardHeader>
                        <CardTitle>Einladung zu {invitation.organisationName}</CardTitle>
                        <CardDescription>
                            Rolle: {invitation.role.label}. {invitation.role.description}
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-3 text-sm">
                        <p>
                            Die Einladung gilt für <span className="font-medium">{invitation.email}</span>.
                        </p>

                        {invitation.status === 'accepted' && <p className="text-muted-foreground">Diese Einladung wurde bereits angenommen.</p>}

                        {invitation.status === 'expired' && (
                            <p className="text-muted-foreground">
                                Diese Einladung ist abgelaufen. Bitte lass dir von der Organisation eine neue schicken.
                            </p>
                        )}

                        {invitation.status === 'pending' && (
                            <p className="text-muted-foreground">Gültig bis {dateTimeFormatter.format(new Date(invitation.expiresAt))} Uhr.</p>
                        )}

                        {invitation.status === 'pending' && signedInEmail && !isForSignedInUser && (
                            <p className="text-red-600 dark:text-red-400">
                                Du bist als {signedInEmail} angemeldet. Melde dich mit {invitation.email} an, um die Einladung anzunehmen.
                            </p>
                        )}

                        {invitation.status === 'pending' && isForSignedInUser && !signedInEmailVerified && (
                            <p>
                                Bitte bestätige zuerst deine E-Mail-Adresse über den Link, den wir dir geschickt haben. Danach kannst du die Einladung
                                annehmen.
                            </p>
                        )}

                        <InputError message={(form.errors as Record<string, string | undefined>).invitation} />
                    </CardContent>

                    {invitation.status === 'pending' && (
                        <CardFooter className="flex flex-wrap gap-2">
                            {signedInEmail === null && (
                                <>
                                    <Button asChild>
                                        <Link href={route('login')}>Anmelden</Link>
                                    </Button>
                                    <Button
                                        asChild
                                        variant="outline"
                                    >
                                        <Link href={route('register')}>Registrieren</Link>
                                    </Button>
                                </>
                            )}

                            {isForSignedInUser && !signedInEmailVerified && (
                                <Button
                                    asChild
                                    variant="outline"
                                >
                                    <Link href={route('verification.notice')}>E-Mail-Adresse bestätigen</Link>
                                </Button>
                            )}

                            {isForSignedInUser && signedInEmailVerified && (
                                <form onSubmit={accept}>
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                                        Einladung annehmen
                                    </Button>
                                </form>
                            )}
                        </CardFooter>
                    )}
                </Card>
            </DefaultContainer>
        </AppLayout>
    );
}
