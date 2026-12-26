<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-11: products that are not in CAFCA yet (reported from the app or loaded from Inventaris.xlsx),
 * their counts, and the CAFCA supplier reference in the mirror. Additive: no existing column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            // stock.supp_ref of CAFCA, read only; used to spot a candidate that already exists
            $table->string('supplier_reference', 100)->nullable()->after('reference');
        });

        Schema::create('magazijn_candidates', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->string('barcode', 64)->nullable()->index();
            $table->string('description');
            $table->string('brand', 100)->nullable();
            $table->string('supplier_reference', 100)->nullable()->index();
            $table->string('unit', 20)->nullable();
            $table->string('warehouse', 50)->nullable();
            $table->string('position', 100)->nullable();
            // pending | existing | created_in_cafca | rejected
            $table->string('status', 16)->default('pending')->index();
            $table->string('reason', 500)->nullable();
            $table->foreignId('matched_product_id')->nullable()->constrained('magazijn_products')->nullOnDelete();
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            // app | inventaris_2025 | inventaris_2026
            $table->string('source', 20)->default('app')->index();
            $table->unsignedInteger('source_row')->nullable();
            // idempotency key of the initial load (artikelnummer, else description); null for the app
            $table->string('import_key', 191)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            // The best "Lijkt op…" suggestion, refreshed by CandidateMatcher::refresh
            $table->string('suggestion_type', 16)->nullable();
            $table->unsignedBigInteger('suggestion_id')->nullable();
            $table->string('suggestion_label')->nullable();
            $table->string('suggestion_reason', 32)->nullable();
            $table->decimal('suggestion_confidence', 3, 2)->nullable()->index();
            $table->dateTime('suggestions_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'import_key']);
        });

        Schema::create('magazijn_candidate_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('magazijn_candidates')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->decimal('quantity', 12, 3);
            $table->string('note')->nullable();
            // The product count this one became when the candidate was matched to an existing article
            $table->foreignId('moved_stock_count_id')->nullable()->constrained('magazijn_stock_counts')->nullOnDelete();
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_candidate_counts');
        Schema::dropIfExists('magazijn_candidates');
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->dropColumn('supplier_reference');
        });
    }
};
