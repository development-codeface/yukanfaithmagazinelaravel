<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['articles', 'magazine_issues'] as $table) {
            if (!Schema::hasColumn($table, 'display_date')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('display_date', 100)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['articles', 'magazine_issues'] as $table) {
            if (Schema::hasColumn($table, 'display_date')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('display_date'));
            }
        }
    }
};
