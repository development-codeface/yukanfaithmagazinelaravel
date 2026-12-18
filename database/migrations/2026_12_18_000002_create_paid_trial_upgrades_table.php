<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('paid_trial_upgrades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_enrollment_id')->constrained('recurring_enrollments')->cascadeOnDelete();
            $table->foreignId('target_enrollment_id')->nullable()->constrained('recurring_enrollments');
            $table->foreignId('plan_id')->nullable()->constrained('plans');
            $table->string('kind', 20);
            $table->string('interval', 8);
            $table->string('delivery_type', 16)->nullable();
            $table->json('delivery_address')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('trial_ends_at');
            $table->json('original_phases');
            $table->string('customer_id', 191);
            $table->string('checkout_session_id', 191)->nullable()->unique();
            $table->string('payment_intent_id', 191)->nullable()->unique();
            $table->string('payment_method_id', 191)->nullable();
            $table->string('invoice_id', 191)->nullable();
            $table->string('status', 20)->default('guarding')->index();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('paid_trial_upgrades'); }
};
