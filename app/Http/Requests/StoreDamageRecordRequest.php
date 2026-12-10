<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDamageRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'damage_type_id' => ['required', 'exists:damage_types,id'],
            'item_description' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ];
    }

    /**
     * Mirrors trg_damage_records_block_cancelled_order at the form layer.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $order = $this->route('order');

            if ($order && $order->status === 'cancelled') {
                $validator->errors()->add('order', 'Cannot report damage against a cancelled order.');
            }

            // The item must be one of this order's line items (picked from a
            // dropdown on the order page), unless the order lists none.
            // The number of pieces can't go past what's on the order, less
            // pieces already covered by an earlier report.
            $items = $order?->damageItemQuantities() ?? [];
            $item = trim((string) $this->input('item_description'));

            if ($items === []) {
                return;
            }

            if (! array_key_exists($item, $items)) {
                $validator->errors()->add('item_description', 'Pick one of the items on this order.');

                return;
            }

            ['total' => $total, 'available' => $available] = $items[$item];
            $quantity = (int) ($this->input('quantity') ?: 1);

            if ($available === 0) {
                $validator->errors()->add('item_description', "All {$total} of the {$item} on this order are already reported.");
            } elseif ($quantity > $available) {
                $validator->errors()->add('quantity', $available === $total
                    ? "This order only has {$total} {$item}."
                    : "Only {$available} more {$item} can be reported on this order ({$total} in total).");
            }
        });
    }
}
