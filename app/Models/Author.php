<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Author extends Model
{
    protected $fillable = [
        'name',
        'image',
        'description',
    ];

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function stories(): HasMany
    {
        return $this->hasMany(Story::class);
    }

    /**
     * URL segment for the author's public page, derived from the name (no slug column).
     */
    public function slug(): string
    {
        return Str::slug($this->name);
    }

    /**
     * Clean SEO URL: /author/{slug} for blogs, /author/{slug}/stories for stories.
     */
    public function url(string $type = 'blogs'): string
    {
        return route('author.show', [
            'slug' => $this->slug(),
            'type' => $type === 'stories' ? 'stories' : null,
        ]);
    }
}
