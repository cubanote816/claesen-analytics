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
            // Some portals publish no per-file link at all: aumass offers one
            // bundle of every tender document and nothing else. That bundle
            // belongs to the manifest, not to any single file, so storing it
            // per document would claim each URL returns that document when it
            // actually returns the whole archive.
            $table->string('bulk_download_url', 1024)->nullable()->after('source_url');
        });

        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_portal_allowed'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_portal_allowed '.
            "CHECK (portal IN ('rib', 'cosinex', 'aumass'))"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_portal_allowed'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_portal_allowed '.
            "CHECK (portal IN ('rib', 'cosinex'))"
        );

        Schema::table('opportunities_document_manifests', function (Blueprint $table) {
            $table->dropColumn('bulk_download_url');
        });
    }
};
