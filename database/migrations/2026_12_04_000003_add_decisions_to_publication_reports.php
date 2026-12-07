<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['pattern_reports', 'blog_reports'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->text('decision')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['pattern_reports', 'blog_reports'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('decision'));
        }
    }
};
