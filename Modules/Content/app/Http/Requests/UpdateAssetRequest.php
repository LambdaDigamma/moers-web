<?php

namespace Modules\Content\Http\Requests;

use Modules\Content\Assets\AssetRepository;

/**
 * The alt text, credits and focus point of an asset. They replace the stored ones as a whole.
 * The container's blueprint checks the fields once more when they are stored.
 */
class UpdateAssetRequest extends OrganisationAssetRequest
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
        return [...$this->dataRules(), 'focus' => ['nullable', 'string', 'regex:'.AssetRepository::FOCUS]];
    }
}
