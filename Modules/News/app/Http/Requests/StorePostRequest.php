<?php

namespace Modules\News\Http\Requests;

/**
 * A new post, written in the CMS by a member who may create content.
 */
class StorePostRequest extends UpsertPostRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createContent', $this->organisation()) ?? false;
    }
}
