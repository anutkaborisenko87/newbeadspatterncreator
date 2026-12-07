<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogReport extends Model
{
    protected $fillable = ['author_id', 'reporter_id', 'blog_post_id', 'scope', 'subject', 'article_text', 'topic', 'message'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }

    public function target(): User|BlogPost|null
    {
        return $this->scope === 'article' ? $this->post : $this->author;
    }
}
