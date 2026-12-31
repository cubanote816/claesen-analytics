<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CLA-910 — two CAFCA project columns the mirror did not keep:
     * `project_address_seq_nr` joins a project to its relation_delivery row
     * (the complex it belongs to) and `customer_type` is the ERP's own client
     * classification. Both are nullable: older mirror rows and ERP rows with
     * no value stay NULL.
     */
    public function up(): void
    {
        Schema::table('intelligence_mirror_projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('project_address_seq_nr')->nullable()->after('relation_id');
            $table->unsignedTinyInteger('customer_type')->nullable()->after('project_address_seq_nr');
        });
    }

    public function down(): void
    {
        Schema::table('intelligence_mirror_projects', function (Blueprint $table) {
            $table->dropColumn(['project_address_seq_nr', 'customer_type']);
        });
    }
};
