<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('reading_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('readable_type');
            $table->unsignedBigInteger('readable_id');
            $table->dateTime('last_read_at', 6);
            $table->unique(['user_id', 'readable_type', 'readable_id'], 'reading_history_user_item_unique');
            $table->index(['user_id', 'last_read_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('reading_histories'); }
};
