import { RichTextEditor } from '@/components/rich-text-editor';
import { type JSONContent } from '@tiptap/react';

/** Stored rich text is a list of nodes; the editor works on a document around them. */
function documentOf(value: unknown): JSONContent {
    return { type: 'doc', content: Array.isArray(value) && value.length > 0 ? (value as JSONContent[]) : [{ type: 'paragraph' }] };
}

function nodesOf(document: JSONContent): JSONContent[] {
    const nodes = document.content ?? [];
    const isBlank = nodes.length === 1 && nodes[0].type === 'paragraph' && (nodes[0].content ?? []).length === 0;

    return isBlank ? [] : nodes;
}

/** Rich text limited to what the apps draw: paragraphs, headings, lists, bold, italic and links. */
export function BardField({
    value,
    onChange,
    invalid,
    disabled = false,
}: {
    value: unknown;
    onChange: (value: JSONContent[]) => void;
    invalid: boolean;
    disabled?: boolean;
}) {
    return (
        <RichTextEditor
            value={documentOf(value)}
            onChange={(document) => onChange(nodesOf(document))}
            invalid={invalid}
            disabled={disabled}
            restricted
        />
    );
}
