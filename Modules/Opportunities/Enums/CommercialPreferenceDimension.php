<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CommercialPreferenceDimension: string
{
    case GeographyCountry = 'geography_country';
    case ProcurementCategory = 'procurement_category';
}
