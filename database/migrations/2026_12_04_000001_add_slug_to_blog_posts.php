<?php

use App\Services\BlogPostSlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('blog_posts', fn (Blueprint $table) => $table->string('slug')->nullable()->unique());

        $connection = DB::connection();
        $connection->table('blog_posts')->select(['id', 'title'])->chunkById(100, function ($posts) use ($connection) {
            foreach ($posts as $post) {
                $connection->table('blog_posts')->where('id', $post->id)
                    ->update(['slug' => BlogPostSlug::unique($connection, $post->title)]);
            }
        });

        Schema::table('blog_posts', fn (Blueprint $table) => $table->string('slug')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
