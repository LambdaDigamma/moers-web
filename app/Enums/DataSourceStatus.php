<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether an outside system still delivers the data of a response.
 */
enum DataSourceStatus: string
{
    /** The source has never delivered data. */
    case Pending = 'pending';

    case Ok = 'ok';

    /** The source has not delivered for longer than it may stay silent. */
    case Outdated = 'outdated';
}
