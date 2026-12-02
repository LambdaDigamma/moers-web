<?php

namespace Modules\Management\Models\Concerns;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Management\Models\Organisation;

/**
 * Content that an organisation owns, through its `organisation_id` column. The owner decides
 * who may edit the content in the CMS (AuthorizesOrganisationContent); it does not change who
 * may read it.
 *
 * The column stays out of the model's array and JSON form: the public v1 endpoints serialise
 * models as they are, and the apps in the stores expect them unchanged. A model whose JSON
 * already carried the column (events) keeps it by overriding serializesOrganisationId().
 */
trait BelongsToOrganisation
{
    public function initializeBelongsToOrganisation(): void
    {
        if (! $this->serializesOrganisationId()) {
            $this->makeHidden('organisation_id');
        }
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    /**
     * Limits the query to the content of the organisation.
     */
    public function scopeOwnedBy(Builder $query, Organisation $organisation): Builder
    {
        return $query->where($this->qualifyColumn('organisation_id'), $organisation->getKey());
    }

    /**
     * Whether the model's array and JSON form include `organisation_id`.
     */
    protected function serializesOrganisationId(): bool
    {
        return false;
    }
}
