<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/** CLA-910 — mirror of CAFCA `relation_group` (client ↔ group membership). */
class MirrorRelationGroupMember extends Model
{
    protected $table = 'intelligence_mirror_relation_group_members';

    protected $fillable = ['relation_id', 'group_id'];
}
