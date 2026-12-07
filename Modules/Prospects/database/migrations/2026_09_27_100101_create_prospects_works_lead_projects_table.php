<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-612 (OPP-022) — the grouped history of what a lead has won: the reason
 * to call them, attached to the company rather than scattered as one row per
 * award.
 *
 * A snapshot, not a live copy. There is deliberately no foreign key to
 * `opportunities_notices`: that module's own `MigrationOwnershipTest` rolls its
 * migrations back and forwards, and a table in another module holding a FK to
 * it would break that drop and would couple migration order across modules.
 * What is stored here is what justifies the phone call.
 *
 * `publication_number` is unique on its own, not per lead: one award was won by
 * one company. If the same company later wins something else, that is a second
 * row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects_works_lead_projects', function (Blueprint $table) {
            $table->id();

            $table->foreignId('works_lead_id')
                ->constrained('prospects_works_leads')
                ->cascadeOnDelete();

            $table->string('publication_number', 64)
                ->unique('prospects_works_lead_projects_publication_unique');

            // 1000, matching `opportunities_notices.title`: real TED titles are
            // paragraphs. The first version of this column was 255 and a real
            // award title blew past it ("... NEUE ORTSMITTE KARLSHULD ..." and
            // its whole object description, ~450 characters).
            $table->string('title', 1000)->nullable();
            $table->string('buyer_name')->nullable();
            $table->decimal('value_amount', 15, 4)->nullable();
            $table->char('value_currency', 3)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('cpv_codes')->nullable();
            $table->timestamp('observed_at');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects_works_lead_projects');
    }
};
