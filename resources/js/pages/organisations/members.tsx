import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { OrganisationTabPage } from '@/pages/organisations/organisation-layout';
import { type OrganisationAccessSharedData, type OrganisationRoleOption, type OrganisationRoleValue } from '@/types/organisation-access';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CircleAlert, LoaderCircle, Mail, RotateCw, Trash2, X } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Member {
    id: number;
    name: string;
    email: string;
    role: OrganisationRoleValue;
    roleLabel: string;
    joinedAt: string | null;
    isCurrentUser: boolean;
}

interface Invitation {
    id: number;
    email: string;
    role: OrganisationRoleValue;
    roleLabel: string;
    expiresAt: string;
    isExpired: boolean;
    invitedBy: string | null;
}

interface MembersProps {
    members: Member[];
    invitations: Invitation[];
    roles: OrganisationRoleOption[];
    assignableRoles: OrganisationRoleValue[];
}

const dateFormatter = new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeZone: 'Europe/Berlin' });

function formatDate(value: string | null): string {
    return value ? dateFormatter.format(new Date(value)) : '–';
}

function RoleSelect({
    id,
    value,
    roles,
    onChange,
    disabled,
}: {
    id?: string;
    value: OrganisationRoleValue;
    roles: OrganisationRoleOption[];
    onChange: (value: OrganisationRoleValue) => void;
    disabled?: boolean;
}) {
    return (
        <Select
            value={value}
            onValueChange={(next) => onChange(next as OrganisationRoleValue)}
            disabled={disabled}
        >
            <SelectTrigger
                id={id}
                className="w-44"
                aria-label="Rolle"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {roles.map((role) => (
                    <SelectItem
                        key={role.value}
                        value={role.value}
                    >
                        {role.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export default function Members({ members, invitations, roles, assignableRoles }: MembersProps) {
    const page = usePage<OrganisationAccessSharedData>();
    const { organisationAccess: access, errors } = page.props;
    const slug = access.organisation.slug;
    const assignable = roles.filter((role) => assignableRoles.includes(role.value));
    const pageError = (errors as Record<string, string | undefined>).member ?? (errors as Record<string, string | undefined>).invitation;

    const inviteForm = useForm<{ email: string; role: OrganisationRoleValue }>({
        email: '',
        role: 'viewer',
    });

    const invite: FormEventHandler = (event) => {
        event.preventDefault();

        inviteForm.post(route('organisations.members.store', { organisation: slug }), {
            preserveScroll: true,
            onSuccess: () => inviteForm.reset('email'),
        });
    };

    const changeRole = (member: Member, role: OrganisationRoleValue) => {
        router.patch(route('organisations.members.update', { organisation: slug, member: member.id }), { role }, { preserveScroll: true });
    };

    const removeMember = (member: Member) => {
        router.delete(route('organisations.members.destroy', { organisation: slug, member: member.id }), { preserveScroll: true });
    };

    const resendInvitation = (invitation: Invitation) => {
        router.post(
            route('organisations.members.invitations.resend', { organisation: slug, invitation: invitation.id }),
            {},
            { preserveScroll: true },
        );
    };

    const cancelInvitation = (invitation: Invitation) => {
        router.delete(route('organisations.members.invitations.destroy', { organisation: slug, invitation: invitation.id }), {
            preserveScroll: true,
        });
    };

    const canManage = (role: OrganisationRoleValue) => assignableRoles.includes(role);

    return (
        <OrganisationTabPage>
            <Head title={`Mitglieder · ${access.organisation.name}`} />

            <Heading
                title="Mitglieder"
                description="Lade Personen ein, vergib Rollen und entferne Mitglieder."
            />

            {pageError && (
                <Alert variant="destructive">
                    <CircleAlert className="size-4" />
                    <AlertDescription>{pageError}</AlertDescription>
                </Alert>
            )}

            <Card>
                <CardHeader>
                    <CardTitle>Person einladen</CardTitle>
                    <CardDescription>
                        Die Person bekommt eine Einladung per E-Mail und tritt über den Link darin bei. Sie meldet sich dazu mit dieser Adresse an
                        oder registriert sich mit ihr.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={invite}
                        className="flex flex-col gap-4 md:flex-row md:items-end"
                    >
                        <div className="grid flex-1 gap-2">
                            <Label htmlFor="invite-email">E-Mail-Adresse</Label>
                            <Input
                                id="invite-email"
                                type="email"
                                value={inviteForm.data.email}
                                onChange={(event) => inviteForm.setData('email', event.target.value)}
                                placeholder="name@beispiel.de"
                                autoComplete="off"
                                required
                            />
                            <InputError message={inviteForm.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="invite-role">Rolle</Label>
                            <RoleSelect
                                id="invite-role"
                                value={inviteForm.data.role}
                                roles={assignable}
                                onChange={(role) => inviteForm.setData('role', role)}
                            />
                            <InputError message={inviteForm.errors.role} />
                        </div>
                        <Button
                            type="submit"
                            disabled={inviteForm.processing}
                        >
                            {inviteForm.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Mail className="size-4" />}
                            Einladen
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Mitglieder ({members.length})</CardTitle>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Rolle</TableHead>
                                <TableHead>Dabei seit</TableHead>
                                <TableHead className="text-right">
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {members.map((member) => (
                                <TableRow key={member.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {member.name}
                                            {member.isCurrentUser && (
                                                <Badge
                                                    variant="secondary"
                                                    className="ml-2"
                                                >
                                                    Du
                                                </Badge>
                                            )}
                                        </div>
                                        <div className="text-muted-foreground text-sm">{member.email}</div>
                                    </TableCell>
                                    <TableCell>
                                        {canManage(member.role) ? (
                                            <RoleSelect
                                                value={member.role}
                                                roles={assignable}
                                                onChange={(role) => changeRole(member, role)}
                                            />
                                        ) : (
                                            <Badge variant="outline">{member.roleLabel}</Badge>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">{formatDate(member.joinedAt)}</TableCell>
                                    <TableCell className="text-right">
                                        {canManage(member.role) && (
                                            <AlertDialog>
                                                <AlertDialogTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`${member.name} entfernen`}
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </AlertDialogTrigger>
                                                <AlertDialogContent>
                                                    <AlertDialogHeader>
                                                        <AlertDialogTitle>
                                                            {member.isCurrentUser ? 'Organisation verlassen?' : `${member.name} entfernen?`}
                                                        </AlertDialogTitle>
                                                        <AlertDialogDescription>
                                                            {member.isCurrentUser
                                                                ? 'Du verlierst den Zugriff auf diese Organisation im CMS.'
                                                                : 'Die Person verliert den Zugriff auf diese Organisation im CMS.'}
                                                        </AlertDialogDescription>
                                                    </AlertDialogHeader>
                                                    <AlertDialogFooter>
                                                        <AlertDialogCancel type="button">Abbrechen</AlertDialogCancel>
                                                        <AlertDialogAction
                                                            type="button"
                                                            className="bg-destructive hover:bg-destructive/90 text-white"
                                                            onClick={() => removeMember(member)}
                                                        >
                                                            Entfernen
                                                        </AlertDialogAction>
                                                    </AlertDialogFooter>
                                                </AlertDialogContent>
                                            </AlertDialog>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Offene Einladungen ({invitations.length})</CardTitle>
                    <CardDescription>Einladungen sind sieben Tage gültig. Erneut senden verschickt einen neuen Link.</CardDescription>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    {invitations.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Keine offenen Einladungen.</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>E-Mail-Adresse</TableHead>
                                    <TableHead>Rolle</TableHead>
                                    <TableHead>Gültig bis</TableHead>
                                    <TableHead className="text-right">
                                        <span className="sr-only">Aktionen</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {invitations.map((invitation) => (
                                    <TableRow key={invitation.id}>
                                        <TableCell>
                                            <div className="font-medium">{invitation.email}</div>
                                            {invitation.invitedBy && (
                                                <div className="text-muted-foreground text-sm">Eingeladen von {invitation.invitedBy}</div>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">{invitation.roleLabel}</Badge>
                                        </TableCell>
                                        <TableCell>
                                            {invitation.isExpired ? (
                                                <Badge variant="destructive">Abgelaufen</Badge>
                                            ) : (
                                                <span className="text-muted-foreground">{formatDate(invitation.expiresAt)}</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {canManage(invitation.role) && (
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => resendInvitation(invitation)}
                                                    >
                                                        <RotateCw className="size-4" />
                                                        Erneut senden
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Einladung an ${invitation.email} zurückziehen`}
                                                        onClick={() => cancelInvitation(invitation)}
                                                    >
                                                        <X className="size-4" />
                                                    </Button>
                                                </div>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </OrganisationTabPage>
    );
}
