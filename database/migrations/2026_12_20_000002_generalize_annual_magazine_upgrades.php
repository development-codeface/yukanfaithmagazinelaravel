<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('annual_magazine_upgrades', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->change();
            $table->string('target_kind', 20)->default('magazine');
            $table->string('target_type', 20)->default('both');
            $table->uuid('idempotency_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        // Existing founders upgrades may not have a plan_id; do not silently
        // discard financial records when rolling back this migration.
        Schema::table('annual_magazine_upgrades', function (Blueprint $table) {
            $table->dropUnique(['idempotency_token']);
            $table->dropColumn(['target_kind', 'target_type', 'idempotency_token']);
        });
    }
};
