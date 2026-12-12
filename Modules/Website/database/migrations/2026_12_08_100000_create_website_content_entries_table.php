<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-798: one row per editable website copy field, addressed by
 * (site, page, section, key, item_index) — the registry is
 * Modules\Website\Content\ContentSchema.
 *
 * `item_index` is NOT NULL on purpose: MySQL treats NULLs as distinct in a
 * unique index, so a nullable column would let a top-level field be inserted
 * twice. 0 means "not a repeater item"; repeater items are numbered from 1.
 *
 * `value` is Spatie-translatable JSON. A translatable field holds
 * {nl, fr, en, de}; any other kind (url, number, enum, untranslated text)
 * holds {"nl": value} only and is never sent to the AI translator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_content_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->restrictOnDelete();
            $table->string('page', 50);
            $table->string('section', 50);
            $table->string('key', 100);
            $table->unsignedSmallInteger('item_index')->default(0);
            $table->json('value');
            $table->string('translation_mode', 16)->default('auto');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['site_id', 'page', 'section', 'key', 'item_index'], 'website_content_entries_address_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_content_entries');
    }
};
