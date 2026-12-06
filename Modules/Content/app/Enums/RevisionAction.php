<?php

namespace Modules\Content\Enums;

/**
 * What a row in `revisions` is: the working copy of a published entry, a snapshot an editor
 * made, or the state an entry was published or unpublished with.
 */
enum RevisionAction: string
{
    case Working = 'working';
    case Revision = 'revision';
    case Publish = 'publish';
    case Unpublish = 'unpublish';
}
