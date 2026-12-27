<?php

namespace App\Http\Requests\Products;

use App\Models\Product;
use App\Support\CurrentShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PATCH) a product. There is deliberately no stock
 * field: stock enters only through stock added or adjustments.
 */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->product();
        if ($product === null) {
            return $this->user()->can('create', Product::class);
        }
        if (! $this->user()->can('update', $product)) {
            return false;
        }

        return ! $this->hasAny(['selling_price', 'box_price', 'cost_price']) || $this->user()->can('changePrices', $product);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->product();
        $req = $product ? 'sometimes' : 'required';
        $money = ['numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'name' => [$req, 'string', 'min:2', 'max:150'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category_id' => [$req, 'integer', CurrentShop::exists('categories')],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'size' => ['sometimes', 'nullable', 'string', 'max:50'],
            'unit' => ['sometimes', Rule::in(['piece', 'pack', 'bottle', 'carton'])],
            'sku' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[A-Z0-9\-]+$/', CurrentShop::unique('products', 'sku')->ignore($product?->id)],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/', CurrentShop::unique('products', 'barcode')->ignore($product?->id)],
            'selling_price' => [$req, ...$money],
            // Selling price for a full box (optional). Empty = pieces × piece price.
            'box_price' => ['sometimes', 'nullable', ...$money],
            'cost_price' => ['sometimes', 'nullable', ...$money],
            'reorder_level' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'units_per_box' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            // Buying price for a whole box; converted to a per-piece cost on the server.
            'cost_price_box' => ['sometimes', 'nullable', ...$money],
            // Stock in hand when the product is first added (pieces). Create only:
            // recorded as an "Opening stock" goods receipt so the ledger stays complete.
            'opening_stock' => [$product ? 'prohibited' : 'sometimes', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.unique' => 'Another product already uses this SKU.',
            'barcode.unique' => 'Another product already uses this barcode.',
            'sku.regex' => 'Use capital letters, numbers and dashes only.',
            'barcode.regex' => 'Use letters and numbers only.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['name', 'brand', 'size', 'barcode'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $value = preg_replace('/\s+/', ' ', trim($this->input($field)));
                $clean[$field] = $value === '' ? null : $value;
            }
        }
        if ($this->has('sku') && is_string($this->input('sku'))) {
            $clean['sku'] = strtoupper(trim($this->input('sku'))) ?: null;
        }
        $this->merge($clean);
    }

    /**
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        $data = collect($this->validated())->except(['confirm_duplicate', 'cost_price_box', 'opening_stock'])->all();

        // Box buying price → per-piece cost, exact decimal maths (rounded to the pesewa).
        if ($this->filled('cost_price_box')) {
            $units = (int) ($data['units_per_box'] ?? $this->product()?->units_per_box ?? 1);
            $perPiece = bcdiv((string) $this->validated('cost_price_box'), (string) $units, 6);
            $data['cost_price'] = bcadd($perPiece, '0.005', 2); // round half up to the pesewa (prices are ≥ 0)
        }

        return $data;
    }

    public function openingStock(): int
    {
        return (int) ($this->validated('opening_stock') ?? 0);
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
