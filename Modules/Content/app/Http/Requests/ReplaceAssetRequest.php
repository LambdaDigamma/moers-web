<?php

namespace Modules\Content\Http\Requests;

/**
 * A new file for an existing asset. It keeps the asset's path, so published content using it
 * shows the new file at once, which needs the right to publish.
 */
class ReplaceAssetRequest extends OrganisationAssetRequest
{
    protected function ability(): string
    {
        return 'publishContent';
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['file' => $this->fileRules()];
    }
}
