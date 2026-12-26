<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_document_manifests', function (Blueprint $table) {
            $table->id();

            // FK and unique index are both named explicitly: the
            // auto-generated names would exceed MySQL's 64-character
            // identifier limit, the same trap CLA-410, CLA-419 and CLA-565
            // already hit on this module.
            $table->foreignId('opportunity_notice_id')
                ->constrained(
                    table: 'opportunities_notices',
                    indexName: 'opportunities_doc_manifests_notice_fk'
                )
                ->restrictOnDelete();

            $table->string('source_url', 1024);
            $table->string('status', 32);
            $table->json('documents')->nullable();
            $table->unsignedSmallInteger('document_count')->default(0);
            $table->char('source_sha256', 64);
            $table->dateTime('fetched_at');
            $table->dateTime('created_at');

            $table->unique(
                ['opportunity_notice_id', 'source_sha256'],
                'opportunities_doc_manifests_notice_source_unique'
            );
        });

        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_status_allowed '.
            "CHECK (status IN ('available', 'no_longer_public'))"
        );

        // A withdrawn tender can never carry documents; an available one may
        // legitimately list zero. Only the impossible direction is constrained.
        DB::statement(
            'ALTER TABLE opportunities_document_manifests ADD CONSTRAINT opportunities_doc_manifests_withdrawn_has_no_documents '.
            "CHECK (status <> 'no_longer_public' OR document_count = 0)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_document_manifests');
    }
};
