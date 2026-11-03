<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Http\Requests\Scan\ResolveScanRequest;
use App\Support\Authorization\AbilityResolver;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian pencarian aset lewat scan QR di form PO (`GET purchase-orders/scan-candidate`, checkpoint 6.5b, S1, S2): satu
 * teks `code` dari kamera. Wewenang S2: `asset.scan-qr` DAN `asset.view` (selain `po.create` + `maintenance.view`
 * yang sudah dijaga middleware rute): pencarian ini membuka nomor dan nama aset, jadi tidak boleh lebih longgar dari
 * layar Aset. Isinya tidak dipercaya; penggolongan dilakukan `ScanCodeResolver`. Batas panjang sama dengan
 * {@see ResolveScanRequest}.
 */
class ResolvePurchaseOrderScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $abilities = app(AbilityResolver::class);

        return $abilities->has($user, 'asset.scan-qr') && $abilities->has($user, 'asset.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:2048'],
        ];
    }
}
