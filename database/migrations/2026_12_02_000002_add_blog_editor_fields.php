<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->string('intro', 500)->nullable();
            $table->uuid('cover_key')->nullable();
            $table->string('body_format', 12)->default('markdown');
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', fn (Blueprint $table) => $table->dropColumn(['intro', 'cover_key', 'body_format']));
    }
};
