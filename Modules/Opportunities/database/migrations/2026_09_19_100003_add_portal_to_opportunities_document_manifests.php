<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_document_manifests', function (Blueprint $table) {
            // Which portal connector produced this manifest. CLA-567 shipped
            // with RIB as the only one, so existing rows are backfilled to it
            // before the column becomes mandatory.
            $table->string('portal', 32)->nullable()->after('opportunity_notice_id');
        });

        DB::table('opportunities_document_manifests')->whereNull('portal')->update(['portal' => 'rib']);

        Schema::table('opportunities_document_manifests', function (Blueprint $table) {
            $table->string('portal', 32)->nullable(false)->change();
        });

        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_portal_allowed '.
            "CHECK (portal IN ('rib', 'cosinex'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_portal_allowed');

        Schema::table('opportunities_document_manifests', function (Blueprint $table) {
            $table->dropColumn('portal');
        });
    }
};
