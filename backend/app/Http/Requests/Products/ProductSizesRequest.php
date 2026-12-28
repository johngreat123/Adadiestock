<?php

namespace App\Http\Requests\Products;

use App\Models\Product;
use App\Support\CurrentShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One product in several sizes, in one go: the name, brand, category and
 * unit once, then each size with its price and the stock in hand now
 * (e.g. Sobolo: Large GH₵3, 40 bottles; Small GH₵1, 50 bottles).
 */
class ProductSizesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $money = ['numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category_id' => ['required', 'integer', CurrentShop::exists('categories')],
            'unit' => ['sometimes', Rule::in(Product::UNITS)],
            'reorder_level' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'sizes' => ['required', 'array', 'min:1', 'max:10'],
            'sizes.*.size' => ['required', 'string', 'max:50'],
            'sizes.*.selling_price' => ['required', ...$money],
            'sizes.*.cost_price' => ['sometimes', 'nullable', ...$money],
            'sizes.*.opening_stock' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sizes.required' => 'Add at least one size.',
            'sizes.*.size.required' => 'Give each size a name, e.g. Small or Large.',
            'sizes.*.selling_price.required' => 'Give each size its price.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $sizes = array_map(fn ($s) => is_array($s) ? ['size' => preg_replace('/\s+/', ' ', trim((string) ($s['size'] ?? '')))] + $s : $s, (array) $this->input('sizes', []));
        $this->merge(['name' => preg_replace('/\s+/', ' ', trim((string) $this->input('name'))), 'sizes' => $sizes]);
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $seen = [];
            foreach ((array) $this->input('sizes', []) as $i => $s) {
                $key = mb_strtolower((string) ($s['size'] ?? ''));
                if ($key !== '' && isset($seen[$key])) {
                    $v->errors()->add("sizes.{$i}.size", 'Two sizes have the same name.');
                }
                $seen[$key] = true;
            }
        }];
    }
}
