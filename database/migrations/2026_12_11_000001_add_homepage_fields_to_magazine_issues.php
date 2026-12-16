<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('magazine_issues', function (Blueprint $table) {
            $table->string('homepage_section', 10)->nullable()->index();
            $table->unsignedBigInteger('homepage_article_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('magazine_issues', function (Blueprint $table) {
            $table->dropIndex(['homepage_section']);
            $table->dropIndex(['homepage_article_id']);
            $table->dropColumn(['homepage_section', 'homepage_article_id']);
        });
    }
};
