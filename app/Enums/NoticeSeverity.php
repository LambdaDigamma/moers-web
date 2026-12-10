<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How prominently clients show a notice. API clients rely on the full list, so it names every
 * level a notice may get, also the ones no notice uses yet.
 */
enum NoticeSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';
}
