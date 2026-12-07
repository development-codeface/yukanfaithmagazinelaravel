<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('subscription_upgrades', fn (Blueprint $table) => $table->unsignedBigInteger('support_minor')->default(0)); }
    public function down(): void { Schema::table('subscription_upgrades', fn (Blueprint $table) => $table->dropColumn('support_minor')); }
};
