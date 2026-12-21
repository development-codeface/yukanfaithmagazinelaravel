<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('prepaid_magazine_changes', function (Blueprint $table) {
            $table->string('target_delivery_type', 16)->default('both');
            $table->string('target_interval', 8)->default('year');
            $table->uuid('stripe_idempotency_token')->nullable()->unique();
        });
        Schema::table('prepaid_founders_changes', function (Blueprint $table) {
            $table->string('target_interval', 8)->default('year');
            $table->uuid('stripe_idempotency_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('prepaid_magazine_changes', function (Blueprint $table) {
            $table->dropUnique(['stripe_idempotency_token']);
            $table->dropColumn(['target_delivery_type', 'target_interval', 'stripe_idempotency_token']);
        });
        Schema::table('prepaid_founders_changes', function (Blueprint $table) {
            $table->dropUnique(['stripe_idempotency_token']);
            $table->dropColumn(['target_interval', 'stripe_idempotency_token']);
        });
    }
};
