<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query pratinjau "Tenggat Berikutnya" (checkpoint 4.5a): hanya tanggal bayar,
 * dengan aturan yang sama persis dengan penuntasan ({@see ChildItemRules::paidDate()}).
 */
class PreviewChildItemSettlementRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['paid_date' => ChildItemRules::paidDate()];
    }
}
