<?php

namespace Modules\Waste\Enums;

enum WasteType: string
{
    case Residual = 'residual';
    case Organic = 'organic';
    case Paper = 'paper';
    case Plastic = 'plastic';
    case Cuttings = 'cuttings';

    public function enniKey(): string
    {
        return match ($this) {
            self::Residual => 'restabfall',
            self::Organic => 'biotonne',
            self::Paper => 'papiertonne',
            self::Plastic => 'gelber_sack',
            self::Cuttings => 'gruenschnitt',
        };
    }
}
