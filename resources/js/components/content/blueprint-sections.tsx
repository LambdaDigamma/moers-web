import { isFieldVisible } from '@/components/content/editor-context';
import { FieldGrid, fieldCellClass } from '@/components/content/field';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

/**
 * The sections of a blueprint tab, each a card of its fields on the field grid. Fields whose
 * conditions do not hold are left out; `renderField` draws each of the others.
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
    /** Smaller cards, as in the sidebar. */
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
                    <Card
                        key={index}
                        className={cn(compact && 'gap-3 py-4')}
                    >
                        {(section.display || section.instructions) && (
                            <CardHeader className={cn(compact && 'px-4')}>
                                {section.display && <CardTitle className={cn(compact && 'text-sm')}>{section.display}</CardTitle>}
                                {section.instructions && <CardDescription>{section.instructions}</CardDescription>}
                            </CardHeader>
                        )}
                        <CardContent className={cn(compact && 'px-4')}>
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
                        </CardContent>
                    </Card>
                );
            })}
        </div>
    );
}
