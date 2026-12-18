<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('annual_magazine_upgrades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('recurring_enrollments');
            $table->foreignId('plan_id')->constrained();
            $table->json('delivery_address');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('target_amount_minor');
            $table->string('currency', 3);
            $table->dateTime('period_end');
            $table->string('status', 24)->default('pending');
            $table->string('checkout_session_id')->nullable()->unique();
            $table->unsignedInteger('checkout_attempt')->default(1);
            $table->dateTime('checkout_expires_at')->nullable();
            $table->string('payment_intent_id')->nullable()->unique();
            $table->string('invoice_id')->nullable()->unique();
            $table->string('customer_id')->nullable();
            $table->timestamps();
            $table->index(['enrollment_id', 'status']);
        });
    }

    public function down(): void { Schema::dropIfExists('annual_magazine_upgrades'); }
};
