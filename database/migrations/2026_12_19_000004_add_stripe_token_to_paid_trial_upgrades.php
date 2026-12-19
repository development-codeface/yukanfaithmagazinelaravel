<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('paid_trial_upgrades', function (Blueprint $table) {
            $table->uuid('stripe_idempotency_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('paid_trial_upgrades', function (Blueprint $table) {
            $table->dropUnique(['stripe_idempotency_token']);
            $table->dropColumn('stripe_idempotency_token');
        });
    }
};
