import { isFieldVisible } from '@/components/content/editor-context';
import { FieldGrid, fieldCellClass } from '@/components/content/field';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

/**
 * A section of the editor as in Statamic's publish form: a gray frame with the heading, around a
 * white card with the content.
 */
export function EditorSection({
    title,
    instructions,
    actions,
    compact = false,
    className,
    children,
}: {
    title?: ReactNode;
    instructions?: ReactNode;
    /** Shown at the end of the heading, such as a link to more. */
    actions?: ReactNode;
    /** Less padding, as in the sidebar. */
    compact?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const hasHeading = Boolean(title || instructions || actions);

    return (
        <section className={cn('bg-muted/70 dark:bg-muted/40 min-w-0 rounded-xl p-1', className)}>
            {hasHeading && (
                <header className={cn('flex items-start gap-3 pt-2 pb-2.5', compact ? 'px-3' : 'px-4')}>
                    <div className="grid min-w-0 flex-1 gap-0.5">
                        {title && <h3 className="text-foreground/80 text-sm font-medium">{title}</h3>}
                        {instructions && <p className="text-muted-foreground text-sm">{instructions}</p>}
                    </div>
                    {actions}
                </header>
            )}
            <div className={cn('bg-background rounded-lg border shadow-xs', compact ? 'p-4' : 'p-5 sm:p-6')}>{children}</div>
        </section>
    );
}

/**
 * The sections of a blueprint tab, each a framed card of its fields on the field grid. Fields
 * whose conditions do not hold are left out; `renderField` draws each of the others.
 */
export function BlueprintSections({
    sections,
    values,
    renderField,
    compact = false,
}: {
    sections: Modules.Content.Data.SectionData[];
    values: Record<string, unknown>;
    renderField: (field: Modules.Content.Data.FieldData) => ReactNode;
    /** Smaller sections, as in the sidebar. */
    compact?: boolean;
}) {
    return (
        <div className={cn('flex flex-col', compact ? 'gap-4' : 'gap-6')}>
            {sections.map((section, index) => {
                const fields = section.fields.filter((field) => isFieldVisible(field, values));

                if (fields.length === 0) {
                    return null;
                }

                return (
                    <EditorSection
                        key={index}
                        title={section.display}
                        instructions={section.instructions}
                        compact={compact}
                    >
                        <FieldGrid>
                            {fields.map((field) => (
                                <div
                                    key={field.handle}
                                    className={fieldCellClass(field)}
                                >
                                    {renderField(field)}
                                </div>
                            ))}
                        </FieldGrid>
                    </EditorSection>
                );
            })}
        </div>
    );
}
