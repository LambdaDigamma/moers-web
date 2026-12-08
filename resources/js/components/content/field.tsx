import { AssetsField } from '@/components/content/assets-field';
import { BardField } from '@/components/content/bard-field';
import { isFieldVisible, useContentEditor } from '@/components/content/editor-context';
import { EntriesField } from '@/components/content/entries-field';
import { LinkField } from '@/components/content/link-field';
import { ReplicatorField } from '@/components/content/replicator-field';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export interface FieldProps {
    field: Modules.Content.Data.FieldData;
    value: unknown;
    onChange: (value: unknown) => void;
    /** Where the field's errors are reported, such as `blocks.2.title`. */
    path: string;
    /** What the server added for the field (labels of picked items, rows, …), if it was loaded. */
    meta?: Record<string, unknown>;
    disabled?: boolean;
    /** Shown in line after the label, such as whether a translation inherits the field. */
    labelAddon?: ReactNode;
}

/** The column span of each field width on the 12-column field grid, once the grid is wide enough. */
const widthClasses: Record<number, string> = {
    25: '@lg:col-span-3',
    33: '@lg:col-span-4',
    50: '@lg:col-span-6',
    66: '@lg:col-span-8',
    75: '@lg:col-span-9',
    100: '@lg:col-span-12',
};

/**
 * The cell of a field on the field grid: the full row in a narrow grid, its `width` in percent of
 * the row from 32rem on. A toggle next to other fields sits on their input line.
 */
export function fieldCellClass(field: Modules.Content.Data.FieldData): string {
    const width = field.width ?? 100;

    return cn('col-span-12 min-w-0', widthClasses[width] ?? widthClasses[100], field.type === 'toggle' && width < 100 && '@lg:self-end @lg:pb-2');
}

/** A 12-column grid of fields that falls back to one column when it is narrow. */
export function FieldGrid({ children, className }: { children: ReactNode; className?: string }) {
    return <div className={cn('@container grid grid-cols-12 gap-x-4 gap-y-5', className)}>{children}</div>;
}

function stringValue(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
}

function maxLength(field: Modules.Content.Data.FieldData): number | undefined {
    const limit = field.config.character_limit;

    return typeof limit === 'number' ? limit : undefined;
}

/** The control of one field, chosen by its fieldtype. A replicator draws the `header` itself, next to its actions. */
function Control({ field, value, onChange, path, meta, disabled, header }: FieldProps & { header: ReactNode }): ReactNode {
    const id = `field-${path}`;
    const { errors } = useContentEditor();
    const invalid = Boolean(errors[path]);

    switch (field.type) {
        case 'text':
        case 'slug':
            return (
                <Input
                    id={id}
                    value={stringValue(value)}
                    maxLength={maxLength(field) ?? (field.type === 'slug' ? 200 : undefined)}
                    placeholder={typeof field.config.placeholder === 'string' ? field.config.placeholder : undefined}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={invalid}
                    disabled={disabled}
                />
            );
        case 'textarea':
            return (
                <Textarea
                    id={id}
                    value={stringValue(value)}
                    maxLength={maxLength(field)}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={invalid}
                    disabled={disabled}
                />
            );
        case 'integer':
            return (
                <Input
                    id={id}
                    type="number"
                    inputMode="numeric"
                    className="max-w-40"
                    min={typeof field.config.min === 'number' ? field.config.min : undefined}
                    max={typeof field.config.max === 'number' ? field.config.max : undefined}
                    value={stringValue(value)}
                    onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))}
                    aria-invalid={invalid}
                    disabled={disabled}
                />
            );
        case 'toggle':
            return (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        id={id}
                        checked={value === true}
                        onCheckedChange={(checked) => onChange(checked === true)}
                        disabled={disabled}
                    />
                    {field.display}
                </label>
            );
        case 'select': {
            const options = (field.config.options ?? {}) as Record<string, string>;

            return (
                <Select
                    value={stringValue(value)}
                    onValueChange={onChange}
                    disabled={disabled}
                >
                    <SelectTrigger
                        id={id}
                        className="max-w-sm"
                        aria-invalid={invalid}
                    >
                        <SelectValue placeholder="Bitte wählen" />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(options).map(([optionValue, label]) => (
                            <SelectItem
                                key={optionValue}
                                value={optionValue}
                            >
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
        }
        case 'replicator':
            return (
                <ReplicatorField
                    header={header}
                    field={field}
                    value={value}
                    onChange={onChange}
                    path={path}
                    meta={meta}
                    disabled={disabled}
                />
            );
        case 'bard':
            return (
                <BardField
                    value={value}
                    onChange={onChange}
                    invalid={invalid}
                    disabled={disabled}
                />
            );
        case 'assets':
            return (
                <AssetsField
                    field={field}
                    value={value}
                    onChange={onChange}
                    meta={meta}
                    disabled={disabled}
                />
            );
        case 'entries':
            return (
                <EntriesField
                    field={field}
                    value={value}
                    onChange={onChange}
                    meta={meta}
                    disabled={disabled}
                />
            );
        case 'link':
            return (
                <LinkField
                    field={field}
                    value={value}
                    onChange={onChange}
                    meta={meta}
                    disabled={disabled}
                />
            );
        default:
            return <p className="text-muted-foreground text-sm">Dieses Feld kann hier noch nicht bearbeitet werden.</p>;
    }
}

/**
 * One field of a blueprint with its label, instructions and error. A toggle carries its label
 * itself.
 */
export function Field(props: FieldProps) {
    const { errors } = useContentEditor();
    const { field, path, labelAddon } = props;
    const label = (
        <>
            {field.display}
            {field.required && <span className="text-destructive"> *</span>}
        </>
    );

    const header = (field.type !== 'toggle' || labelAddon) && (
        <div className="flex min-w-0 flex-wrap items-center gap-2">
            {field.type !== 'toggle' && <Label htmlFor={`field-${path}`}>{label}</Label>}
            {labelAddon}
        </div>
    );

    return (
        <div
            className="grid grid-cols-1 gap-2"
            data-field-path={path}
            data-field-error={errors[path] ? true : undefined}
        >
            {field.type !== 'replicator' && header}
            {field.instructions && field.type !== 'replicator' && <p className="text-muted-foreground -mt-1 text-xs">{field.instructions}</p>}
            <Control
                {...props}
                header={header}
            />
            <InputError message={errors[path]} />
        </div>
    );
}

/**
 * The fields of a blueprint section or replicator set next to each other, each shown only while
 * its conditions hold.
 */
export function Fields({
    fields,
    values,
    onChange,
    pathPrefix,
    meta,
    disabled,
}: {
    fields: Modules.Content.Data.FieldData[];
    values: Record<string, unknown>;
    onChange: (handle: string, value: unknown) => void;
    pathPrefix: string;
    meta?: Record<string, { meta?: Record<string, unknown> } | undefined>;
    disabled?: boolean;
}) {
    return (
        <FieldGrid>
            {fields
                .filter((field) => isFieldVisible(field, values))
                .map((field) => (
                    <div
                        key={field.handle}
                        className={fieldCellClass(field)}
                    >
                        <Field
                            field={field}
                            value={values[field.handle]}
                            onChange={(value) => onChange(field.handle, value)}
                            path={pathPrefix === '' ? field.handle : `${pathPrefix}.${field.handle}`}
                            meta={meta?.[field.handle]?.meta}
                            disabled={disabled}
                        />
                    </div>
                ))}
        </FieldGrid>
    );
}
