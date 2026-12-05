<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-615 (OPP-025) — where a prospect is from, now that region stops answering
 * that question for non-Belgian companies.
 *
 * Decided with the user: emptying `region_id` without putting something in its
 * place would leave management unable to see where these companies are, and the
 * CRM had **no country field at all** — only the Belgian region and a free-text
 * contact address. A country buried inside a text field can be read one record
 * at a time and cannot be filtered or counted.
 *
 * It sits on the prospect rather than on the location because the country is a
 * fact about the company, not about one of its addresses.
 *
 * ISO 3166-1 alpha-2, matching what the ingestion writes into
 * `opportunities_notices.country_code` (CLA-583, CLA-608): one canonical format,
 * alpha-2, everywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects_prospects', function (Blueprint $table) {
            $table->char('country_code', 2)->nullable()->after('federation');
        });
    }

    public function down(): void
    {
        Schema::table('prospects_prospects', function (Blueprint $table) {
            $table->dropColumn('country_code');
        });
    }
};
