<?php

declare(strict_types=1);

namespace Modules\FieldOps\Enums;

enum TerrainOutlineSource: string
{
    case SURVEY = 'survey';
    case AS_BUILT = 'as_built';
    case IMAGERY = 'imagery';
    case GPS = 'gps';
    case MANUAL = 'manual';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
