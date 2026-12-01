<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SLUGS = ['footer_telegram', 'footer_facebook', 'footer_instagram'];

    public function up(): void
    {
        $now = now();
        DB::table('layouts')->insertOrIgnore(array_map(fn (string $slug) => [
            'slug' => $slug,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::SLUGS));
    }

    public function down(): void
    {
        DB::table('layouts')->whereIn('slug', self::SLUGS)->delete();
    }
};
