<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('prepaid_magazine_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_enrollment_id')->unique()->constrained('recurring_enrollments');
            $table->foreignId('target_enrollment_id')->nullable()->unique()->constrained('recurring_enrollments');
            $table->foreignId('target_plan_id')->constrained('plans');
            $table->json('delivery_address');
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 24)->default('pending');
            $table->string('checkout_session_id')->nullable()->unique();
            $table->unsignedInteger('checkout_attempt')->default(1);
            $table->string('payment_intent_id')->nullable()->unique();
            $table->string('invoice_id')->nullable()->unique();
            $table->string('customer_id')->nullable();
            $table->string('payment_method_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prepaid_magazine_changes');
    }
};
