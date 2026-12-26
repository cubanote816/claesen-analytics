<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum RelevanceAssessment: string
{
    case Relevant = 'relevant';
    case Irrelevant = 'irrelevant';
    case NotSure = 'not_sure';
}
