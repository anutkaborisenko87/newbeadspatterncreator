<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['blog_likes', 'blog_comment_blocks'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->primary(['user_id', 'blog_post_id']);
                $table->index('blog_post_id');
            });
        }

        Schema::create('blog_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('blog_comments')->nullOnDelete();
            $table->text('comment');
            $table->timestamps();
            $table->index(['blog_post_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_comments');
        Schema::dropIfExists('blog_comment_blocks');
        Schema::dropIfExists('blog_likes');
    }
};
