<?php

namespace App\Http\Requests\Assets;

use App\Models\AssetDraft;
use App\Support\Assets\AssetDraftRules;
use App\Support\Transfers\InterTenantGrantReceiver;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan sebagai Draft dari wizard Catat Aset (SCR-C04), checkpoint 4.2a.
 * Hanya bentuk isian yang diperiksa; kelengkapan diperiksa saat finalisasi
 * ({@see AssetDraftRules::finalize()}). `intent=finalize` berarti petugas
 * menekan Finalkan di langkah Tinjau: draft disimpan dulu, lalu diteruskan ke
 * SCR-C09.
 */
class SaveAssetDraftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Draft penerima hibah: isian yang diabaikan server (nilai, tanggal, umur, nota, Mitra, jumlah)
        // dan penanda sumber perolehan dibuang SEBELUM validasi, supaya wizard yang mengirim balik
        // payload draft apa adanya tidak ditolak 422 oleh isian yang toh dibuang (5.6b).
        $draft = $this->route('draft');

        if ($draft instanceof AssetDraft && $draft->isGrant()) {
            foreach ([...InterTenantGrantReceiver::IGNORED_PAYLOAD_KEYS, 'acquisition_source'] as $key) {
                $this->getInputSource()->remove($key);
            }
        }

        $tidied = [];

        foreach (['name_note', 'brand', 'model_type', 'serial_number', 'invoice_number'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
                $tidied[$field] = $value === '' ? null : $value;
            }
        }

        // Rincian per unit Input Massal: rapikan nomor seri, kosong menjadi null.
        if (is_array($this->input('bulk_units'))) {
            $tidied['bulk_units'] = array_values(array_map(function (mixed $unit): array {
                $serial = is_array($unit) && is_string($unit['serial_number'] ?? null)
                    ? trim((string) preg_replace('/\s+/u', ' ', $unit['serial_number']))
                    : '';
                $room = is_array($unit) && is_string($unit['location_id'] ?? null) ? $unit['location_id'] : '';

                $custom = array_filter(
                    is_array($unit) && is_array($unit['custom_fields'] ?? null) ? $unit['custom_fields'] : [],
                    fn (mixed $value): bool => is_string($value) && $value !== '',
                );

                return ['serial_number' => $serial === '' ? null : $serial, 'location_id' => $room === '' ? null : $room, 'custom_fields' => $custom];
            }, $this->input('bulk_units')));
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...app(AssetDraftRules::class)->draft(),
            'intent' => ['nullable', 'in:draft,finalize'],
        ];
    }

    public function wantsToFinalize(): bool
    {
        return $this->input('intent') === 'finalize';
    }
}
