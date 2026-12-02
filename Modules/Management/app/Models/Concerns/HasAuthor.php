<?php

namespace Modules\Management\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Content that remembers the user who created it, through its nullable `created_by` column, so
 * authors can later edit their own drafts. Content from importers has no author. The column
 * stays out of the model's array and JSON form, which the public v1 endpoints serve as it is.
 */
trait HasAuthor
{
    public function initializeHasAuthor(): void
    {
        $this->makeHidden('created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
