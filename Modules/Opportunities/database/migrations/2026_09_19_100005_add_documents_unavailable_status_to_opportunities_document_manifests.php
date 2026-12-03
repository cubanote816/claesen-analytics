<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_status_allowed'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_status_allowed '.
            "CHECK (status IN ('available', 'no_longer_public', 'documents_unavailable'))"
        );

        // 'available' is the only status that may legitimately carry
        // documents; both 'no_longer_public' (confirmed gone) and the new
        // 'documents_unavailable' (a real, still-valid tender whose page
        // simply did not render a document table -- CLA-572) always mean
        // zero here.
        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_withdrawn_has_no_documents'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_non_available_has_no_documents '.
            "CHECK (status = 'available' OR document_count = 0)"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_non_available_has_no_documents'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_withdrawn_has_no_documents '.
            "CHECK (status <> 'no_longer_public' OR document_count = 0)"
        );

        DB::statement(
            'ALTER TABLE opportunities_document_manifests DROP CONSTRAINT opportunities_doc_manifests_status_allowed'
        );
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_status_allowed '.
            "CHECK (status IN ('available', 'no_longer_public'))"
        );
    }
};
