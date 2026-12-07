<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->foreignId('subscriber_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['subscriber_id', 'author_id']);
        });

        Schema::table('patterns', function (Blueprint $table) {
            $table->boolean('subscribers_only')->default(false);
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pattern_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->longText('body');
            $table->boolean('subscribers_only');
            $table->boolean('allow_download')->default(false);
            $table->boolean('allow_copy')->default(false);
            $table->timestamps();
        });

        Schema::create('blog_images', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->uuid('key');
            $table->string('mime', 32);
            $table->longText('contents');
            $table->primary(['blog_post_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_images');
        Schema::dropIfExists('blog_posts');
        Schema::table('patterns', fn (Blueprint $table) => $table->dropColumn('subscribers_only'));
        Schema::dropIfExists('subscriptions');
    }
};
