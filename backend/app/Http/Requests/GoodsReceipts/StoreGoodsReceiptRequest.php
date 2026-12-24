<?php

namespace App\Http\Requests\GoodsReceipts;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::GoodsReceive->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.damaged' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one item.',
            'items.*.product_id.distinct' => 'This product is already on the list.',
            'items.*.quantity.min' => 'Enter at least 1.',
            'received_on.before_or_equal' => 'The date cannot be in the future.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('items', []) as $i => $line) {
                if (is_array($line) && (int) ($line['damaged'] ?? 0) > (int) ($line['quantity'] ?? 0)) {
                    $validator->errors()->add("items.{$i}.damaged", 'Damaged cannot be more than the quantity received.');
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('received_on')) {
            $this->merge(['received_on' => now()->toDateString()]);
        }
    }
}
