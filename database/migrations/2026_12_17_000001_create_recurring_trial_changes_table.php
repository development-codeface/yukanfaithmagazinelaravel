<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recurring_trial_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('plan_name');
            $table->string('interval', 10);
            $table->string('delivery_type', 20);
            $table->json('delivery_address')->nullable();
            $table->unsignedInteger('amount_minor');
            $table->string('status', 20)->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_trial_changes');
    }
};
