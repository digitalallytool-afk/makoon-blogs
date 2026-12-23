<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a category, story category or author used to cascade and silently delete
 * every post/story under it. Switch those keys to RESTRICT so the database refuses instead.
 * Only constraints change: no rows are touched.
 */
return new class extends Migration
{
    /**
     * @var array<string, list<array{column: string, on: string}>>
     */
    private array $keys = [
        'posts' => [
            ['column' => 'category_id', 'on' => 'categories'],
            ['column' => 'author_id', 'on' => 'authors'],
        ],
        'stories' => [
            ['column' => 'story_category_id', 'on' => 'story_categories'],
            ['column' => 'author_id', 'on' => 'authors'],
        ],
        'categories' => [
            ['column' => 'parent_id', 'on' => 'categories'],
        ],
    ];

    public function up(): void
    {
        $this->setDeleteRule('restrict');
    }

    public function down(): void
    {
        $this->setDeleteRule('cascade');
    }

    private function setDeleteRule(string $rule): void
    {
        foreach ($this->keys as $tableName => $keys) {
            Schema::table($tableName, function (Blueprint $table) use ($keys, $rule) {
                foreach ($keys as $key) {
                    $table->dropForeign([$key['column']]);
                    $table->foreign($key['column'])->references('id')->on($key['on'])->onDelete($rule);
                }
            });
        }
    }
};
