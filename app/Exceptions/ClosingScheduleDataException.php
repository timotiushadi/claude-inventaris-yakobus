<?php

namespace App\Exceptions;

use App\Support\Maintenance\VendorCompletionScheduleAdvancer;
use LogicException;

/**
 * Data PO rusak yang membuat jadwal aset tidak dapat dinilai saat Ditutup (aset tanpa baris kerja vendor selesai, atau status
 * aset tidak ditemukan; checkpoint 6.11e). Dilempar {@see VendorCompletionScheduleAdvancer}. Jenis khusus supaya payload Detail PO
 * hanya menelan kasus ini (dilaporkan, kotak tidak ditawarkan); penulis saat Tutup tetap gagal keras.
 */
class ClosingScheduleDataException extends LogicException {}
