<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/** CLA-910 — mirror of CAFCA `relation_groups` (client group labels). */
class MirrorRelationGroup extends Model
{
    protected $table = 'intelligence_mirror_relation_groups';

    public $incrementing = false;

    protected $fillable = ['id', 'descr_l1', 'descr_l2'];
}
