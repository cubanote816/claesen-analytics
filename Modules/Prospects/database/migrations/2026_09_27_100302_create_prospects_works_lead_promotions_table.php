<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-615 (OPP-025) — the record of one promotion, and the evidence behind it.
 *
 * Promoting a lead writes a person's name, email and phone into the CRM. That
 * is the processing the legitimate-interest test of CLA-442 has to justify, and
 * this table is what makes it defensible rather than merely possible: which
 * lead, which award it came from, when the source XML was read, and who decided
 * to promote it.
 *
 * Append-only by convention: evidence that can be edited is not evidence. One
 * lead promotes once, enforced by the unique index rather than by application
 * logic.
 *
 * Index and foreign-key names are explicit: the generated ones run past MySQL's
 * 64-character identifier limit, the trap this repo has hit before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects_works_lead_promotions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('works_lead_id')
                ->constrained('prospects_works_leads')
                ->restrictOnDelete();

            $table->foreignId('prospect_id')
                ->constrained('prospects_prospects')
                ->restrictOnDelete();

            // The award whose eForms XML supplied the contact, so the source of
            // a stored email is always answerable.
            $table->string('publication_number', 64)->nullable();

            $table->timestamp('xml_observed_at')->nullable();

            $table->foreignId('promoted_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('promoted_at');
            $table->dateTime('created_at');

            $table->unique('works_lead_id', 'prospects_works_lead_promotions_lead_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects_works_lead_promotions');
    }
};
