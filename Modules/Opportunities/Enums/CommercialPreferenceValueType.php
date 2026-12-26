<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CommercialPreferenceValueType: string
{
    case IsoCountryCode = 'iso_country_code';
    case InternalCategoryCode = 'internal_category_code';
}
