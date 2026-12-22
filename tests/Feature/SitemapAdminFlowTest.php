<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Post;
use App\Models\Story;
use App\Models\StoryCategory;
use App\Models\User;
use App\Services\SitemapService;

beforeEach(function () {
    $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    config(['app.url' => 'https://makoons.com/blogs']);

    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->category = Category::create(['name' => 'Parenting', 'slug' => 'parenting']);
    $this->storyCategory = StoryCategory::create(['name' => 'Tales', 'slug' => 'tales']);
    $this->author = Author::create(['name' => 'Jane Writer']);

    $this->sitemap = fn (string $file) => file_get_contents(SitemapService::path($file));
});

test('creating, editing and deleting a post through the admin updates the blogs sitemap', function () {
    $this->actingAs($this->admin)->post(route('posts.store'), [
        'title' => 'Fresh Post', 'content' => 'Body', 'status' => 'published',
        'category_id' => $this->category->id, 'author_id' => $this->author->id,
    ])->assertRedirect(route('allPost'));

    expect(($this->sitemap)('blogs-sitemap.xml'))->toContain('<loc>https://makoons.com/blogs/fresh-post</loc>');

    $post = Post::firstWhere('slug', 'fresh-post');
    $this->actingAs($this->admin)->put(route('posts.update', $post), [
        'title' => 'Fresh Post', 'slug' => 'renamed-post', 'content' => 'Body', 'status' => 'published',
        'category_id' => $this->category->id, 'author_id' => $this->author->id,
    ])->assertRedirect(route('allPost'));

    $xml = ($this->sitemap)('blogs-sitemap.xml');
    expect($xml)->toContain('<loc>https://makoons.com/blogs/renamed-post</loc>')
        ->and($xml)->not->toContain('/blogs/fresh-post');

    $this->actingAs($this->admin)->delete(route('posts.destroy', $post->fresh()))->assertRedirect();

    expect(($this->sitemap)('blogs-sitemap.xml'))->not->toContain('renamed-post');
});

test('a draft post is kept out of the sitemap until it is published', function () {
    $this->actingAs($this->admin)->post(route('posts.store'), [
        'title' => 'Hidden Draft', 'content' => 'Body', 'status' => 'draft',
        'category_id' => $this->category->id, 'author_id' => $this->author->id,
    ]);

    expect(($this->sitemap)('blogs-sitemap.xml'))->not->toContain('hidden-draft');

    $post = Post::firstWhere('slug', 'hidden-draft');
    $this->actingAs($this->admin)->put(route('posts.update', $post), [
        'title' => 'Hidden Draft', 'content' => 'Body', 'status' => 'published',
        'category_id' => $this->category->id, 'author_id' => $this->author->id,
    ]);

    expect(($this->sitemap)('blogs-sitemap.xml'))->toContain('/blogs/hidden-draft');
});

test('a scheduled post joins the sitemap only once it is live', function () {
    $this->actingAs($this->admin)->post(route('posts.store'), [
        'title' => 'Coming Soon', 'content' => 'Body', 'status' => 'published',
        'published_at' => now('Asia/Kolkata')->addHours(3)->format('Y-m-d\TH:i'),
        'category_id' => $this->category->id, 'author_id' => $this->author->id,
    ]);

    expect(($this->sitemap)('blogs-sitemap.xml'))->not->toContain('coming-soon');

    $this->travel(4)->hours();
    touch(SitemapService::path('sitemap.xml'), now()->subHours(4)->getTimestamp());
    $this->artisan('app:publish-scheduled')->assertSuccessful();

    expect(($this->sitemap)('blogs-sitemap.xml'))->toContain('<loc>https://makoons.com/blogs/coming-soon</loc>');
});

test('creating and deleting a story through the admin updates the stories sitemap on the root domain', function () {
    $this->actingAs($this->admin)->post(route('stories.store'), [
        'title' => 'Bedtime Tale', 'content' => 'Body', 'status' => 'published',
        'story_category_id' => $this->storyCategory->id, 'author_id' => $this->author->id,
    ])->assertRedirect(route('allStory'));

    expect(($this->sitemap)('stories-sitemap.xml'))->toContain('<loc>https://makoons.com/stories/bedtime-tale</loc>');

    $story = Story::firstWhere('slug', 'bedtime-tale');
    $this->actingAs($this->admin)->delete(route('stories.destroy', $story))->assertRedirect();

    expect(($this->sitemap)('stories-sitemap.xml'))->not->toContain('bedtime-tale');
});
