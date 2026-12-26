<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan devices editable in the office and on site (KNX-68, S1/S2/S5).
 *
 *   - `source` (`ai` | `template` | `manual` | `field`): every device before this migration
 *     came from the AI analysis, so the column default backfills old rows as `ai`.
 *   - `client_id`: the field app's idempotency key for a device it adds. Like the other field
 *     keys (`knx_devices`, boards, device slots, conflicts, visits) it is globally unique;
 *     the unique index makes the retry race-safe and NULLs (every office/AI row) may repeat.
 *   - `symbol_id`, `bbox` and `doubts` become nullable: a `manual` or `field` device has no
 *     PDF symbol (S2).
 *   - `knx_plan_device_sets`: one row per document page holding its `revision`, bumped on any
 *     office or field write, so the office PUT can detect a concurrent field edit (S5).
 *
 * down(): restoring NOT NULL cannot keep a device that has no `symbol_id` or `bbox`, so those
 * rows (manual/field devices, which did not exist before this migration) are DELETED rather
 * than given a made-up symbol; rows with only `doubts` null get `[]`. Rolling back this
 * migration therefore discards manual/field data by design.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->string('source', 10)->default('ai')->after('status');
            $table->string('client_id', 64)->nullable()->after('source');
            $table->unique('client_id', 'knx_plan_devices_client_id_unique');
            $table->string('symbol_id', 32)->nullable()->change();
            $table->json('bbox')->nullable()->change();
            $table->json('doubts')->nullable()->change();
        });

        Schema::create('knx_plan_device_sets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('knx_projects')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('knx_documents')->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();

            $table->unique(['document_id', 'page'], 'knx_plan_device_sets_doc_page_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knx_plan_device_sets');

        DB::table('knx_plan_devices')->whereNull('symbol_id')->orWhereNull('bbox')->delete();
        DB::table('knx_plan_devices')->whereNull('doubts')->update(['doubts' => '[]']);

        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->dropUnique('knx_plan_devices_client_id_unique');
            $table->dropColumn(['source', 'client_id']);
            $table->string('symbol_id', 32)->nullable(false)->change();
            $table->json('bbox')->nullable(false)->change();
            $table->json('doubts')->nullable(false)->change();
        });
    }
};
