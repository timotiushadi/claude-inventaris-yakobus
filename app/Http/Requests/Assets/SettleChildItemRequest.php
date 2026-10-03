<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemRules;
use App\Support\Assets\ChildItems\ChildItemSettler;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Tuntaskan Item Anak Tipe A (checkpoint 4.5a): tanggal bayar (tidak
 * melewati hari ini WIB), biaya opsional (>= 0, dua desimal), catatan opsional,
 * dan `period_due_date` -- tenggat yang dilihat pengguna, dicocokkan dengan
 * tenggat aktif oleh {@see ChildItemSettler} supaya permintaan ganda tidak
 * menuntaskan dua periode.
 */
class SettleChildItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['note', 'cost'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ChildItemRules::settlement();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cost.regex' => __('validation.custom.child_item.cost_invalid')];
    }
}
