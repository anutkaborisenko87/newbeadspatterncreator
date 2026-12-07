<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

class BlogPostSlug
{
    public static function unique(ConnectionInterface $connection, string $title, ?int $exclude = null): string
    {
        $base = rtrim(substr(Str::slug($title, language: 'uk'), 0, 200), '-') ?: 'article';
        if (ctype_digit($base) || in_array($base, ['new', 'liked', 'authors'], true)) {
            $base = 'article-'.$base;
        }

        $posts = $connection->table('blog_posts');
        if ($exclude !== null) {
            $posts->where('id', '!=', $exclude);
        }

        $slug = $base;
        for ($suffix = 2; (clone $posts)->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
