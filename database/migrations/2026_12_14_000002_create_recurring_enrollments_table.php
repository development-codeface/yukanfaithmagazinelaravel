<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recurring_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->string('kind', 24);
            $table->string('interval', 12);
            $table->string('delivery_type', 16)->nullable();
            $table->json('delivery_address')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status', 32)->default('pending');
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->string('stripe_schedule_id')->nullable()->unique();
            $table->unsignedInteger('checkout_attempt')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->boolean('cancel_requested')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'kind', 'status']);
        });
        Schema::create('recurring_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_enrollment_id')->constrained('recurring_enrollments')->cascadeOnDelete();
            $table->string('stripe_invoice_id')->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->timestamp('paid_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_payments');
        Schema::dropIfExists('recurring_enrollments');
    }
};
