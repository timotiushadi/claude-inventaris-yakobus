<?php

namespace App\Exceptions;

use DomainException;

/**
 * Penolakan perubahan Item Anak yang melanggar aturan model (BR-66, BR-34/35,
 * checkpoint 4.5a). Pesan hanya untuk log dan pengembang; jangan ditampilkan
 * ke layar (ADR-0010).
 */
class ChildItemException extends DomainException
{
    public static function immutableColumn(string $column): self
    {
        return new self("Kolom [{$column}] Item Anak tidak boleh berubah setelah dibuat (BR-66): Item Anak melekat pada satu aset dan satu tipe selamanya.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] Item Anak hanya boleh berubah lewat penulis resminya (penuntasan Tipe A atau perubahan status Tipe B); tidak ada edit langsung.");
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant Item Anak harus sama dengan tenant aset induknya (ADR-0001).');
    }

    public static function cannotDelete(): self
    {
        return new self('Item Anak tidak dapat dihapus permanen: riwayatnya hanya-tambah (BR-65). Nonaktifkan lewat `is_active`.');
    }

    public static function upsertRejected(): self
    {
        return new self('Upsert massal Item Anak ditolak: ia melewati pemeriksaan tenant dan penjaga kolom saat baris dibuat.');
    }

    public static function historyMismatch(): self
    {
        return new self('Aset dan tenant baris riwayat harus sama dengan aset dan tenant Item Anak induknya (ADR-0001).');
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom terjaga Item Anak; hanya kolom terjaga yang dapat dibuka lewat unlocking().");
    }
}
