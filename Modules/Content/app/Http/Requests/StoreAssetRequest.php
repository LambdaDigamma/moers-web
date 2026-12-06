<?php

namespace Modules\Content\Http\Requests;

/**
 * An image a member uploads into one of the organisation's asset containers, with its alt text
 * and credits.
 */
class StoreAssetRequest extends OrganisationAssetRequest
{
    protected function ability(): string
    {
        return 'createContent';
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['file' => $this->fileRules(), ...$this->dataRules()];
    }
}
