<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Category rules (docs/phase1-design.md §2). Every change is audit-logged.
 */
class CategoryService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array{name: string, icon?: string|null, colour?: string|null, is_active?: bool}  $data
     */
    public function create(array $data): Category
    {
        return DB::transaction(function () use ($data) {
            $category = new Category($data);
            $category->slug = $this->uniqueSlug($data['name']);
            $category->sort_order = (int) Category::query()->lockForUpdate()->max('sort_order') + 1;
            $category->save();

            $this->logger->log('category.created', $category, new: $this->snapshot($category));

            return $category;
        });
    }

    /**
     * @param  array{name?: string, icon?: string|null, colour?: string|null, is_active?: bool}  $data
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {
            $old = $this->snapshot($category);
            $category->fill($data);
            if ($category->isDirty('name')) {
                $category->slug = $this->uniqueSlug($category->name, $category->id);
            }
            if (! $category->isDirty()) {
                return $category;
            }
            $category->save();

            $this->logger->log('category.updated', $category, old: $old, new: $this->snapshot($category));

            return $category;
        });
    }

    /**
     * Apply a new order. The list must contain every category exactly once,
     * so a stale screen can never silently drop or duplicate positions.
     *
     * @param  list<int>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            $existing = Category::query()->lockForUpdate()->pluck('sort_order', 'id');

            $given = array_map('intval', $orderedIds);
            $sortedGiven = $given;
            sort($sortedGiven);
            $sortedExisting = $existing->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($sortedGiven !== $sortedExisting) {
                throw new BusinessRuleException(
                    'The category list has changed. Refresh and try again.',
                    'CATEGORY_LIST_CHANGED',
                    409,
                );
            }

            foreach ($given as $position => $id) {
                if ((int) $existing[$id] !== $position + 1) {
                    Category::query()->whereKey($id)->update(['sort_order' => $position + 1]);
                }
            }

            $this->logger->log('category.reordered', new: ['order' => $given]);
        });
    }

    /**
     * A category that has (or ever had) products cannot be deleted; the owner
     * must reassign the products or deactivate the category instead.
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category) {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            $count = $category->products()->count();

            if ($count > 0) {
                throw new BusinessRuleException(
                    "This category has {$count} product(s). Move them to another category or deactivate it instead.",
                    'CATEGORY_HAS_PRODUCTS',
                    409,
                    ['products_count' => [(string) $count]],
                );
            }

            $snapshot = $this->snapshot($category);
            $category->delete();
            $this->logger->log('category.deleted', $category, old: $snapshot);
        });
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $n = 2;
        while (Category::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Category $category): array
    {
        return $category->only(['name', 'slug', 'icon', 'colour', 'is_active']);
    }
}
