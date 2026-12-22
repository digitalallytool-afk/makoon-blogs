<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Post;
use App\Models\Story;
use App\Models\StoryCategory;
use App\Services\SitemapService;

beforeEach(function () {
    $this->author = Author::create(['name' => 'Rajan Sharma']);
});

test('author blogs page is served at a clean url with an exact canonical', function () {
    $this->get('/author/rajan-sharma')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/author/rajan-sharma').'">', false);
});

test('author stories page is served at a clean url with an exact canonical', function () {
    $this->get('/author/rajan-sharma/stories')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/author/rajan-sharma/stories').'">', false);
});

test('old query string author urls redirect permanently to clean urls', function () {
    $this->get('/author?author=rajan-sharma')->assertStatus(301)->assertRedirect('/author/rajan-sharma');
    $this->get('/author?author=rajan-sharma&type=stories')->assertStatus(301)->assertRedirect('/author/rajan-sharma/stories');
});

test('near miss slug redirects to the canonical author url', function () {
    $this->get('/author/rajan')->assertStatus(301)->assertRedirect('/author/rajan-sharma');
});

test('unknown author returns 404 and unknown type segment does not match', function () {
    $this->get('/author/nobody-here')->assertNotFound();
    $this->get('/author/rajan-sharma/videos')->assertNotFound();
});

test('author model builds clean urls', function () {
    expect($this->author->url())->toBe(url('/author/rajan-sharma'))
        ->and($this->author->url('stories'))->toBe(url('/author/rajan-sharma/stories'));
});

test('blogs sitemap lists author pages only for authors with published content', function () {
    config(['app.url' => 'https://makoons.com/blogs']);
    $category = Category::create(['name' => 'Parenting', 'slug' => 'parenting']);
    $storyCategory = StoryCategory::create(['name' => 'Tales', 'slug' => 'tales']);
    $storyOnly = Author::create(['name' => 'Story Teller']);
    Author::create(['name' => 'Empty Writer']);

    Post::create(['title' => 'Live', 'slug' => 'live', 'content' => 'x', 'status' => 'published', 'category_id' => $category->id, 'author_id' => $this->author->id]);
    Post::create(['title' => 'Draft', 'slug' => 'draft', 'content' => 'x', 'status' => 'draft', 'category_id' => $category->id, 'author_id' => $storyOnly->id]);
    Story::create(['title' => 'Tale', 'slug' => 'tale', 'content' => 'x', 'status' => 'published', 'story_category_id' => $storyCategory->id, 'author_id' => $storyOnly->id]);

    app(SitemapService::class)->generate();
    $xml = file_get_contents(SitemapService::path('blogs-sitemap.xml'));

    expect($xml)
        ->toContain('<loc>https://makoons.com/blogs/author/rajan-sharma</loc>')
        ->not->toContain('<loc>https://makoons.com/blogs/author/rajan-sharma/stories</loc>')
        ->toContain('<loc>https://makoons.com/blogs/author/story-teller/stories</loc>')
        ->not->toContain('<loc>https://makoons.com/blogs/author/story-teller</loc>')
        ->not->toContain('empty-writer');
});
