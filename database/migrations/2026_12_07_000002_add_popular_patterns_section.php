<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $homePageId = DB::table('pages')->where('home', true)->value('id');
        $slug = 'popular_patterns_section';
        if ($homePageId === null || DB::table('page_sections')->where('slug', $slug)->exists()) {
            return;
        }

        DB::table('page_sections')->insert([
            'slug' => $slug,
            'page_id' => $homePageId,
            'order' => (int) DB::table('page_sections')->where('page_id', $homePageId)->max('order') + 1,
            'validation_rules' => json_encode(config("page_sections.{$slug}.validation_rules"), JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('page_sections')->where('slug', 'popular_patterns_section')->delete();
    }
};
