<?php

namespace Modules\News\Http\Requests;

/**
 * Changes to a post of the organisation, by a member who may edit it.
 */
class UpdatePostRequest extends UpsertPostRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->ownPost()) ?? false;
    }
}
