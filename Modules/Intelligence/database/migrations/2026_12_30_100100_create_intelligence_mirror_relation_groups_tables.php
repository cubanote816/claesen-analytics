<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CLA-910 — mirror of CAFCA's client groups: `relation_groups` (the group
     * labels, e.g. a football club or a municipality) and `relation_group`
     * (which client belongs to which group). Both are replaced as a whole on
     * every sync, so a group or membership removed in the ERP disappears here.
     */
    public function up(): void
    {
        Schema::create('intelligence_mirror_relation_groups', function (Blueprint $table) {
            // The ERP id, not an auto-increment.
            $table->unsignedInteger('id')->primary();
            $table->string('descr_l1')->nullable();
            $table->string('descr_l2')->nullable();
            $table->timestamps();
        });

        Schema::create('intelligence_mirror_relation_group_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('relation_id')->index();
            $table->unsignedInteger('group_id')->index();
            $table->unique(['relation_id', 'group_id'], 'mirror_relation_group_members_pair_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_mirror_relation_group_members');
        Schema::dropIfExists('intelligence_mirror_relation_groups');
    }
};
