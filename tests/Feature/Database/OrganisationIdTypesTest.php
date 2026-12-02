<?php

use Illuminate\Support\Facades\DB;

/**
 * @return array<string, string>
 */
function organisationIdColumnTypes(): array
{
    return collect(DB::select(<<<'SQL'
        SELECT table_name, data_type FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND ((table_name = 'organisations' AND column_name = 'id') OR column_name = 'organisation_id')
        SQL))
        ->mapWithKeys(fn (object $column): array => [$column->table_name => $column->data_type])
        ->all();
}

/**
 * @return array<string, string>
 */
function organisationForeignKeys(): array
{
    return collect(DB::select(<<<'SQL'
        SELECT conrelid::regclass::text AS table_name, pg_get_constraintdef(oid) AS definition FROM pg_constraint
        WHERE confrelid = 'organisations'::regclass AND contype = 'f'
        SQL))
        ->mapWithKeys(fn (object $constraint): array => [$constraint->table_name => $constraint->definition])
        ->all();
}

it('stores every organisation id as a bigint', function () {
    expect(array_unique(array_values(organisationIdColumnTypes())))->toBe(['bigint'])
        ->and(organisationIdColumnTypes())->toHaveKeys(['organisations', 'organisation_user', 'groups', 'events', 'organisation_invitations']);
});

it('keeps generating organisation ids from a bigint sequence', function () {
    $sequence = DB::selectOne("SELECT data_type FROM information_schema.sequences WHERE sequence_name = 'organisations_id_seq'");
    $default = DB::selectOne("SELECT column_default FROM information_schema.columns WHERE table_name = 'organisations' AND column_name = 'id'");

    expect($sequence->data_type)->toBe('bigint')
        ->and($default->column_default)->toContain("nextval('organisations_id_seq'");
});

it('keeps the actions of the foreign keys to organisations', function () {
    expect(organisationForeignKeys())
        ->organisation_user->toBe('FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON UPDATE CASCADE ON DELETE CASCADE')
        ->groups->toBe('FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON UPDATE CASCADE ON DELETE SET NULL')
        ->organisation_invitations->toBe('FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON UPDATE CASCADE ON DELETE CASCADE');
});

it('keeps the organisation of a group optional', function () {
    $nullable = DB::selectOne("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'groups' AND column_name = 'organisation_id'");

    expect($nullable->is_nullable)->toBe('YES');
});
