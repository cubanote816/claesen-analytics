<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_capability_registry_entries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->collation('utf8mb4_bin');
            $table->string('name', 255);
            $table->string('description', 2000)->nullable();
            $table->string('status', 16)->default('draft');
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique('key', 'opportunities_capability_registry_key_unique');
        });

        DB::statement(
            'ALTER TABLE opportunities_capability_registry_entries ADD CONSTRAINT opportunities_capability_status_allowed '.
            "CHECK (status IN ('draft', 'active', 'inactive'))"
        );

        Schema::create('opportunities_commercial_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 16);
            $table->foreignId('opportunity_source_id')
                ->nullable()
                ->constrained('opportunities_sources', 'id', 'opportunities_preferences_source_fk')
                ->restrictOnDelete();
            $table->unsignedBigInteger('scope_source_key')
                ->virtualAs('COALESCE(opportunity_source_id, 0)');
            $table->string('dimension', 32);
            $table->string('value_type', 32);
            $table->string('declared_value', 191)->collation('utf8mb4_bin');
            $table->string('disposition', 16);
            $table->boolean('is_active')->default(false);
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['scope_source_key', 'dimension', 'value_type', 'declared_value', 'disposition'],
                'opportunities_preferences_declaration_unique'
            );
        });

        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_scope_allowed '.
            "CHECK (scope IN ('global', 'source'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_dimension_allowed '.
            "CHECK (dimension IN ('geography_country', 'procurement_category'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_value_type_allowed '.
            "CHECK (value_type IN ('iso_country_code', 'internal_category_code'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_disposition_allowed '.
            "CHECK (disposition IN ('preferred', 'excluded'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_scope_source_pairing '.
            "CHECK ((scope = 'global' AND opportunity_source_id IS NULL) OR (scope = 'source' AND opportunity_source_id IS NOT NULL))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_dimension_type_pairing '.
            "CHECK ((dimension = 'geography_country' AND value_type = 'iso_country_code') OR (dimension = 'procurement_category' AND value_type = 'internal_category_code'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_preferences ADD CONSTRAINT opportunities_preferences_declared_value_shape '.
            "CHECK ((value_type = 'iso_country_code' AND REGEXP_LIKE(declared_value, '^[A-Z]{2}$', 'c')) OR ".
            "(value_type = 'internal_category_code' AND REGEXP_LIKE(declared_value, '^[A-Za-z0-9_-]{1,64}$', 'c')))"
        );

        Schema::create('opportunities_digest_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('display_name')->nullable();
            $table->text('delivery_email')->nullable();
            $table->boolean('is_active')->default(false);
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('confirmed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });

        // Note: confirmed_at/confirmed_by_user_id and user_id are targets of
        // nullOnDelete() foreign keys (ON DELETE SET NULL). MySQL 8 (error 3823)
        // rejects a CHECK constraint on any column governed by such a
        // referential action, so the confirmation-pairing and
        // active-requires-identity invariants are enforced by
        // DigestRecipient's model-level saving guard instead.
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_digest_recipients');
        Schema::dropIfExists('opportunities_commercial_preferences');
        Schema::dropIfExists('opportunities_capability_registry_entries');
    }
};
