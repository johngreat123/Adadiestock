<?php

namespace App\Http\Requests\Sales;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The client sends only what was sold and how it was paid. Prices and totals
 * are always computed on the server.
 */
class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::SalesCreate->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            // Sales made offline carry the time they happened on the till (synced later).
            'sold_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'after:'.now()->subDays(14)->toIso8601String()],
            // A sale means the customer has paid; how they paid is not recorded.
            // Older app versions still send these, so they are accepted.
            'payment_method' => ['nullable', Rule::in(['cash', 'momo', 'card'])],
            'momo_ref' => ['nullable', 'string', 'max:50'],
            // Who bought (optional): for the customer's history.
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\s()-]{9,20}$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one item to the sale.',
            'customer_phone.regex' => 'Enter a phone number like 024 411 1222.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('idempotency_key'))) {
            $this->merge(['idempotency_key' => strtolower($this->input('idempotency_key'))]);
        }
    }
}
