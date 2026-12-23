<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Post;
use App\Models\Story;
use App\Models\StoryCategory;
use App\Models\User;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->category = Category::create(['name' => 'Parenting', 'slug' => 'parenting']);
    $this->storyCategory = StoryCategory::create(['name' => 'Tales', 'slug' => 'tales']);
    $this->author = Author::create(['name' => 'Jane Writer']);
    $this->post = Post::create(['title' => 'Keep Me', 'slug' => 'keep-me', 'content' => 'x', 'status' => 'published', 'category_id' => $this->category->id, 'author_id' => $this->author->id]);
    $this->story = Story::create(['title' => 'Keep Tale', 'slug' => 'keep-tale', 'content' => 'x', 'status' => 'published', 'story_category_id' => $this->storyCategory->id, 'author_id' => $this->author->id]);
});

test('deleting a category moves its posts to Uncategorized without an error', function () {
    $this->actingAs($this->admin)->delete(route('categories.destroy', $this->category))->assertSessionHas('success');

    $fallback = Category::where('slug', 'uncategorized')->firstOrFail();
    $this->assertDatabaseMissing('categories', ['id' => $this->category->id]);
    $this->assertDatabaseHas('posts', ['id' => $this->post->id, 'category_id' => $fallback->id]);
});

test('deleting an author hands posts and stories to Makoons Team without an error', function () {
    $this->actingAs($this->admin)->delete(route('authors.destroy', $this->author))->assertSessionHas('success');

    $fallback = Author::where('name', 'Makoons Team')->firstOrFail();
    $this->assertDatabaseMissing('authors', ['id' => $this->author->id]);
    $this->assertDatabaseHas('posts', ['id' => $this->post->id, 'author_id' => $fallback->id]);
    $this->assertDatabaseHas('stories', ['id' => $this->story->id, 'author_id' => $fallback->id]);
});

test('deleting a story category moves its stories to Uncategorized without an error', function () {
    $this->actingAs($this->admin)->delete(route('storyCategories.destroy', $this->storyCategory))->assertSessionHas('success');

    $fallback = StoryCategory::where('slug', 'uncategorized')->firstOrFail();
    $this->assertDatabaseMissing('story_categories', ['id' => $this->storyCategory->id]);
    $this->assertDatabaseHas('stories', ['id' => $this->story->id, 'story_category_id' => $fallback->id]);
});

test('moved post still opens on the site', function () {
    $this->actingAs($this->admin)->delete(route('categories.destroy', $this->category));
    $this->actingAs($this->admin)->delete(route('authors.destroy', $this->author));

    $this->get('/keep-me')->assertOk()->assertSee('Makoons Team');
});

test('database itself refuses to cascade delete posts and stories', function () {
    expect(fn () => $this->category->delete())->toThrow(QueryException::class)
        ->and(fn () => $this->author->delete())->toThrow(QueryException::class)
        ->and(fn () => $this->storyCategory->delete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('posts', ['id' => $this->post->id]);
    $this->assertDatabaseHas('stories', ['id' => $this->story->id]);
});

test('empty category, story category and author can still be deleted', function () {
    $emptyCategory = Category::create(['name' => 'Empty', 'slug' => 'empty']);
    $emptyStoryCategory = StoryCategory::create(['name' => 'Empty Tales', 'slug' => 'empty-tales']);
    $emptyAuthor = Author::create(['name' => 'Nobody']);

    $this->actingAs($this->admin)->delete(route('categories.destroy', $emptyCategory))->assertSessionHas('success');
    $this->actingAs($this->admin)->delete(route('storyCategories.destroy', $emptyStoryCategory))->assertSessionHas('success');
    $this->actingAs($this->admin)->delete(route('authors.destroy', $emptyAuthor))->assertSessionHas('success');

    $this->assertDatabaseMissing('categories', ['id' => $emptyCategory->id]);
    $this->assertDatabaseMissing('story_categories', ['id' => $emptyStoryCategory->id]);
    $this->assertDatabaseMissing('authors', ['id' => $emptyAuthor->id]);
});
