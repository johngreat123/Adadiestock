<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use App\Support\CurrentShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PATCH) a category. On update every field is optional.
 */
class CategoryRequest extends FormRequest
{
    public const COLOURS = ['sun', 'tangerine', 'leaf', 'sky', 'rose', 'lilac', 'ink', 'sand'];

    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category
            ? $this->user()->can('update', $category)
            : $this->user()->can('create', Category::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $required = $category instanceof Category ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'min:2', 'max:80',
                CurrentShop::unique('categories', 'name')->ignore($category instanceof Category ? $category->id : null)],
            'icon' => ['sometimes', 'nullable', 'string', 'max:40'],
            'colour' => ['sometimes', 'nullable', Rule::in(self::COLOURS)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'A category with this name already exists.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => preg_replace('/\s+/', ' ', trim((string) $this->input('name')))]);
        }
    }
}
