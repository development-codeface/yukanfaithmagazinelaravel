<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('founders_circle_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('monthly_amount_minor');
            $table->unsignedInteger('annual_amount_minor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::table('founders_circle_settings')->insert(['id' => 1, 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    public function down(): void { Schema::dropIfExists('founders_circle_settings'); }
};
