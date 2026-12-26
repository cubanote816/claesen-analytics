<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-612 (OPP-022) — the company that won a works or design contract, which
 * is a potential client for lighting and its associated electrical
 * installation.
 *
 * Deliberately NOT a `prospects_prospects` row: `Campaign::resolveAudience()`
 * resolves `ALL_SUBSCRIBED` as every unsubscribed prospect, filtering by
 * nothing else. A company living there would be emailed by any sports campaign
 * set to "All subscribed", and a family column would not help because that
 * query never looks at it. Separation has to be structural.
 *
 * No contact data: the person's name, email and phone belong to the promotion
 * step, not to ingestion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects_works_leads', function (Blueprint $table) {
            $table->id();

            // The deduplication key. Never the raw winner identifier: measured
            // on 100 real awards, that field is present 90% of the time but
            // clean only 64%, and carries VAT labels, country-less numbers,
            // commercial-register strings and the literal sentinel
            // "keine Angabe". WinnerIdentity builds this key.
            $table->string('company_key', 191)->unique('prospects_works_leads_company_key_unique');

            // As published on the award, for a human to read.
            $table->string('company_name');

            // Normalised when usable, null otherwise. Kept beside the key so a
            // reviewer can see what the key was derived from.
            $table->string('company_identifier')->nullable();

            $table->char('country_code', 2)->nullable();

            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects_works_leads');
    }
};
