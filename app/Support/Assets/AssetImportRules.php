<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Models\Asset;

/**
 * Konstanta dan pemetaan tetap Impor Excel (SCR-C06, checkpoint 4.3b, G-18).
 * Dipakai bersama oleh {@see AssetImportTemplateBuilder} (menulis header) dan
 * {@see AssetImportProcessor} (membaca & mencocokkan header kembali).
 */
class AssetImportRules
{
    /** Batas baris per sekali impor, gabungan seluruh sheet (keputusan pemilik proyek 28 September 2026). */
    public const MAX_ROWS = 500;

    /**
     * Header kolom inti -> kunci field internal, urut sama dengan
     * {@see AssetImportTemplateBuilder::coreHeaders()}.
     *
     * @return array<string, string>
     */
    public static function coreFields(): array
    {
        return [
            'Jenis Barang *' => 'item_name',
            'Merek' => 'brand',
            'Tipe' => 'model_type',
            'No. Seri' => 'serial_number',
            'Ruangan *' => 'room_label',
            'Divisi Pengelola *' => 'division_label',
            'Bentuk Barang *' => 'unit_type_label',
            'Sumber Perolehan *' => 'acquisition_source_label',
            'Nomor Nota (wajib bila Pembelian)' => 'invoice_number',
            'Tanggal Pembelian (opsional)' => 'purchase_date_raw',
            'Mitra (wajib bila Pembelian)' => 'mitra_label',
            'Donatur (isi bila Donasi)' => 'donor_label',
            'Tgl. Perolehan - Tanggal' => 'acquired_day',
            'Tgl. Perolehan - Bulan' => 'acquired_month',
            'Tgl. Perolehan - Tahun *' => 'acquired_year',
            'Harga Barang *' => 'purchase_price',
            'Biaya Lain-lain' => 'other_costs',
        ];
    }

    /**
     * @return array<string, string> label Indonesia -> nilai kolom `unit_type`
     */
    public static function unitTypeLabels(): array
    {
        return [
            'benda sendiri' => Asset::UNIT_BENDA_SENDIRI,
            'wadah/set' => Asset::UNIT_WADAH_SET,
        ];
    }

    /**
     * @return array<string, string> label Indonesia -> nilai kolom `acquisition_source`
     */
    public static function acquisitionSourceLabels(): array
    {
        return [
            'pembelian' => AcquisitionSource::Pembelian->value,
            'donasi' => AcquisitionSource::Donasi->value,
        ];
    }

    /**
     * @return array<string, string> label Indonesia -> nilai Custom Field Boolean ('1'/'0')
     */
    public static function booleanLabels(): array
    {
        return [
            'ya' => '1',
            'tidak' => '0',
        ];
    }
}
