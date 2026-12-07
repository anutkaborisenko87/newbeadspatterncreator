<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('blog_posts', fn (Blueprint $table) => $table->boolean('publication_blocked')->default(false));
        Schema::table('users', fn (Blueprint $table) => $table->boolean('blog_suspended')->default(false));

        Schema::create('blog_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('blog_post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 12);
            $table->string('subject');
            $table->longText('article_text')->nullable();
            $table->string('topic', 32);
            $table->text('message');
            $table->string('status', 12)->default('pending');
            $table->timestamps();
            $table->index(['reporter_id', 'author_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_reports');
        Schema::table('blog_posts', fn (Blueprint $table) => $table->dropColumn('publication_blocked'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('blog_suspended'));
    }
};
