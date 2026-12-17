<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('founders_trial_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_enrollment_id')->constrained()->cascadeOnDelete();
            $table->string('interval', 10);
            $table->unsignedInteger('amount_minor');
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['recurring_enrollment_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('founders_trial_changes'); }
};
