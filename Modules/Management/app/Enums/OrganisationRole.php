<?php

namespace Modules\Management\Enums;

/**
 * The fixed roles a member can hold in an organisation, stored on the
 * membership row (organisation_user.role). Each role includes every ability
 * of the roles below it.
 */
enum OrganisationRole: string
{
    case Owner = 'owner';
    case Editor = 'editor';
    case Author = 'author';
    case Viewer = 'viewer';

    /**
     * The single source of truth for what each role may do.
     *
     * @return list<OrganisationAbility>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Viewer => [
                OrganisationAbility::ViewContent,
            ],
            self::Author => [
                ...self::Viewer->abilities(),
                OrganisationAbility::CreateContent,
                OrganisationAbility::EditOwnContent,
            ],
            self::Editor => [
                ...self::Author->abilities(),
                OrganisationAbility::EditAllContent,
                OrganisationAbility::PublishContent,
                OrganisationAbility::DeleteContent,
            ],
            self::Owner => [
                ...self::Editor->abilities(),
                OrganisationAbility::ManageMembers,
                OrganisationAbility::ManageSettings,
            ],
        };
    }

    public function grants(OrganisationAbility $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    /**
     * Higher numbers are more powerful roles.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Viewer => 1,
            self::Author => 2,
            self::Editor => 3,
            self::Owner => 4,
        };
    }

    public function isAtLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    /**
     * Whether a member with this role may give someone the given role,
     * i.e. never more than their own.
     */
    public function canAssign(self $role): bool
    {
        return $this->isAtLeast($role);
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Inhaber:in',
            self::Editor => 'Redakteur:in',
            self::Author => 'Autor:in',
            self::Viewer => 'Leser:in',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Verwaltet Mitglieder und Einstellungen und darf alle Inhalte bearbeiten.',
            self::Editor => 'Darf alle Inhalte erstellen, bearbeiten, veröffentlichen und löschen.',
            self::Author => 'Darf Inhalte erstellen und eigene Entwürfe bearbeiten.',
            self::Viewer => 'Darf Inhalte der Organisation ansehen.',
        };
    }

    /**
     * The roles a member with this role may hand out, most powerful first.
     *
     * @return list<self>
     */
    public function assignableRoles(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role): bool => $this->canAssign($role)));
    }

    /**
     * @return array{value: string, label: string, description: string}
     */
    public function toOption(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'description' => $this->description(),
        ];
    }
}
