<?php

namespace App\Support\Portal;

use App\Enums\WorkSessionCloseReason;

/**
 * Tujuh varian SCR-H07 (UI Blueprint, ADR-0013 butir 9, 10). Nilai enum = potongan URL
 * `/portal/berakhir/{varian}`; {@see self::langKey()} = kunci teks `portal.ended.*` dan nilai prop `variant`.
 *
 * `Invalid` dipakai untuk SEMUA kegagalan yang tidak boleh dibedakan dari luar (token cacat, tidak dikenal, kode tenant
 * salah, tenant nonaktif, token lama sesudah Terbitkan Ulang, PO Selesai/Ditutup); varian lain hanya terlihat oleh
 * pemegang token asli. `Reopen` = halaman netral tanpa cookie sah.
 */
enum PortalEndedVariant: string
{
    case Invalid = 'tidak-berlaku';
    case Reopen = 'buka-kembali';
    case ClosedByOfficer = 'ditutup-petugas';
    case AutoAfterWork = 'otomatis-setelah-pengerjaan';
    case AutoAfterOpen = 'otomatis-setelah-dibuka';
    case PoCancelled = 'po-dibatalkan';
    case Submitted = 'dikirim';

    public function langKey(): string
    {
        return match ($this) {
            self::Invalid => 'invalid',
            self::Reopen => 'reopen',
            self::ClosedByOfficer => 'closed_by_officer',
            self::AutoAfterWork => 'auto_after_work',
            self::AutoAfterOpen => 'auto_after_open',
            self::PoCancelled => 'po_cancelled',
            self::Submitted => 'submitted',
        };
    }

    /**
     * Varian untuk sesi yang sudah tertutup. `$anchor` ('first_work' | 'opened') hanya membedakan penutupan otomatis.
     */
    public static function forClosed(WorkSessionCloseReason $reason, string $anchor): self
    {
        return match ($reason) {
            WorkSessionCloseReason::Petugas => self::ClosedByOfficer,
            WorkSessionCloseReason::Otomatis => $anchor === 'first_work' ? self::AutoAfterWork : self::AutoAfterOpen,
            WorkSessionCloseReason::PoDibatalkan => self::PoCancelled,
            WorkSessionCloseReason::Dikirim => self::Submitted,
        };
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_map(fn (self $variant): string => $variant->value, self::cases());
    }
}
