<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('scheduled_membership_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_enrollment_id')->constrained('recurring_enrollments')->cascadeOnDelete();
            $table->foreignId('target_enrollment_id')->constrained('recurring_enrollments')->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->timestamp('starts_at');
            $table->timestamps();
            $table->index(['source_enrollment_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('scheduled_membership_changes'); }
};
