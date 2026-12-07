<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-790 — announcements can be a top bar (as before) or a scroll-triggered
 * modal with a title, image and call to action. Existing rows become
 * dismissible bars through the column defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->string('type', 16)->default('bar')->after('site_id');
            $table->json('title')->nullable()->after('type');
            $table->json('cta_label')->nullable();
            $table->string('cta_url', 2048)->nullable();
            $table->unsignedTinyInteger('trigger_scroll')->default(40);
            $table->boolean('dismissible')->default(true);
            $table->integer('priority')->default(0);
            $table->index(['site_id', 'status', 'priority'], 'website_announcements_site_status_priority_index');
        });
    }

    public function down(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->dropIndex('website_announcements_site_status_priority_index');
            $table->dropColumn(['type', 'title', 'cta_label', 'cta_url', 'trigger_scroll', 'dismissible', 'priority']);
        });
    }
};
