<?php

namespace App\Support\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Exceptions\PurchaseOrderPaymentException;
use DateTimeImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Aturan isian Draft PO yang dipakai bersama FormRequest dan {@see PurchaseOrderWriter} (checkpoint 6.5a,
 * D-4): batas uang, jumlah, dan banyak baris, serta perhitungan total dalam SEN integer (string, tidak pernah
 * float; pola `AssetFinalizer::cents()`). Total PO TIDAK disimpan; dihitung `SUM` saat dibaca (6.5b).
 */
class PurchaseOrderRules
{
    /** Harga satuan: paling banyak 12 digit bulat dan 2 desimal, bukan negatif, titik sebagai pemisah. */
    public const PRICE_PATTERN = '/^\d{1,12}(\.\d{1,2})?$/';

    public const QUANTITY_MIN = 1;

    public const QUANTITY_MAX = 9999;

    public const MIN_ITEMS = 1;

    public const MAX_ITEMS = 100;

    public const NOTE_MAX = 2000;

    public const PROBLEM_MAX = 5000;

    public const ITEM_NOTE_MAX = 1000;

    /** Perihal lembar PO (6.6c, Q-2): wajib, paling banyak 150 karakter. */
    public const SUBJECT_MAX = 150;

    /** Batas tahun Rencana Pengerjaan (6.6c, Q-3): tanggal lampau boleh, tetapi tahun di luar rentang ini salah ketik. */
    public const PLAN_YEAR_MIN = 2000;

    public const PLAN_YEAR_MAX = 2099;

    /**
     * Perihal lembar: dirapikan (trim), paling banyak {@see self::SUBJECT_MAX} karakter. Fungsi MURNI tanpa query
     * (6.6c): dipanggil penulis DI LUAR transaksi, di samping {@see self::normalizeItems()}. `$required` benar untuk
     * penulis Draft (wajib), salah hanya bila pemanggil sengaja mengizinkan kosong (mengembalikan null).
     *
     * @throws PurchaseOrderException
     */
    public static function normalizeSubject(mixed $value, bool $required): ?string
    {
        if ($value !== null && ! is_string($value)) {
            throw PurchaseOrderException::invalidInput('perihal harus berupa teks');
        }

        // `Str::trim` (bukan `trim()`): sama dengan middleware TrimStrings, yang juga membuang NBSP dan spasi lebar nol.
        $subject = Str::trim((string) $value);

        if ($subject === '') {
            if ($required) {
                throw PurchaseOrderException::invalidInput('perihal wajib diisi');
            }

            return null;
        }

        if (mb_strlen($subject) > self::SUBJECT_MAX) {
            throw PurchaseOrderException::invalidInput('perihal paling banyak '.self::SUBJECT_MAX.' karakter');
        }

        return $subject;
    }

    /**
     * Rencana Pengerjaan (6.6c, Q-3): mulai dan selesai BERPASANGAN (keduanya diisi atau keduanya kosong), selesai
     * >= mulai, tanggal lampau boleh, tahun {@see self::PLAN_YEAR_MIN}..{@see self::PLAN_YEAR_MAX}. Fungsi MURNI tanpa
     * query. String kosong dan null sama-sama "kosong".
     *
     * @return array{0: string|null, 1: string|null} [mulai, selesai] dalam `Y-m-d`
     *
     * @throws PurchaseOrderException
     */
    public static function normalizePlan(mixed $start, mixed $end): array
    {
        $from = self::calendarDate($start, 'tanggal mulai');
        $to = self::calendarDate($end, 'tanggal selesai');

        if (($from === null) !== ($to === null)) {
            throw PurchaseOrderException::invalidInput('rencana pengerjaan harus diisi berpasangan (mulai dan selesai)');
        }

        // Tanggal `Y-m-d` yang sah berurutan secara leksikografis, jadi perbandingan string aman.
        if ($from !== null && $to !== null && $to < $from) {
            throw PurchaseOrderException::invalidInput('tanggal selesai tidak boleh sebelum tanggal mulai');
        }

        return [$from, $to];
    }

    /**
     * Apakah `$value` tanggal kalender `Y-m-d` yang sah (bolak-balik) dan tahunnya dalam batas Rencana Pengerjaan.
     * Dipakai juga FormRequest supaya aturan tanggal hanya satu.
     */
    public static function isPlanDate(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return false;
        }

        $year = (int) $date->format('Y');

        return $year >= self::PLAN_YEAR_MIN && $year <= self::PLAN_YEAR_MAX;
    }

    /**
     * @throws PurchaseOrderException
     */
    private static function calendarDate(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! self::isPlanDate($value)) {
            throw PurchaseOrderException::invalidInput($label.' tidak sah (harus Y-m-d, tahun '.self::PLAN_YEAR_MIN.' sampai '.self::PLAN_YEAR_MAX.')');
        }

        return $value;
    }

    /**
     * Harga satuan dalam sen. Tidak melewati float.
     */
    public static function cents(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Sen menjadi string desimal dua angka ("4501501.50").
     */
    public static function fromCents(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Jumlah daftar nilai desimal "x.yy" (kolom `decimal(18,2)`) menjadi string "x.yy", tanpa float (6.5b, aturan
     * uang). Bagian rupiah dan bagian sen dijumlah TERPISAH sebagai int lalu dibawa: 100 baris bernilai maksimum
     * melewati `PHP_INT_MAX` bila dijumlah dalam sen, sedangkan jumlah bagian rupiahnya tidak.
     *
     * @param  array<int, mixed>  $values  string desimal tersimpan
     */
    public static function sumTotals(array $values): string
    {
        $whole = 0;
        $fraction = 0;

        foreach ($values as $value) {
            [$units, $cents] = array_pad(explode('.', (string) $value, 2), 2, '');
            $whole += (int) $units;
            $fraction += (int) str_pad(substr($cents, 0, 2), 2, '0');
        }

        $whole += intdiv($fraction, 100);

        return $whole.'.'.str_pad((string) ($fraction % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Nilai uang tersimpan atau terhitung ("x.yy" atau bilangan bulat): hanya digit, paling banyak 2 desimal, tanpa tanda. */
    private const MONEY_PATTERN = '/^(\d{1,19})(?:\.(\d{1,2}))?$/D';

    /**
     * Membandingkan dua nilai uang (6.11c, aturan uang): -1, 0, atau 1. Tanpa float, tanpa `bc*`, tanpa SUM SQL. Bagian rupiah dan
     * bagian sen dibandingkan TERPISAH: rupiah sebagai deretan digit (panjang lalu leksikografis, aman untuk 19 digit yang melewati
     * `PHP_INT_MAX`), sen sebagai int.
     *
     * @throws InvalidArgumentException bila salah satu bukan nilai uang sah (mis. `1e3`, `-1`, tiga desimal)
     */
    public static function compareMoney(string $a, string $b): int
    {
        [$wholeA, $centsA] = self::splitMoney($a);
        [$wholeB, $centsB] = self::splitMoney($b);

        $byWhole = strlen($wholeA) <=> strlen($wholeB) ?: strcmp($wholeA, $wholeB);

        return $byWhole !== 0 ? ($byWhole <=> 0) : ($centsA <=> $centsB);
    }

    /**
     * Selisih `$a - $b` sebagai "x.yy" (mis. sisa tagihan), rupiah dan sen dikurangkan terpisah dengan meminjam 100 sen. Tanpa float.
     *
     * @throws InvalidArgumentException bila salah satu bukan nilai uang sah atau lebih dari 18 digit bulat
     * @throws LogicException bila `$a` < `$b`
     */
    public static function subtractMoney(string $a, string $b): string
    {
        if (self::compareMoney($a, $b) < 0) {
            throw new LogicException('Pengurangan uang tidak boleh menghasilkan nilai negatif.');
        }

        [$wholeA, $centsA] = self::splitMoney($a);
        [$wholeB, $centsB] = self::splitMoney($b);

        if (strlen($wholeA) > 18 || strlen($wholeB) > 18) {
            throw new InvalidArgumentException('Nilai uang melebihi batas pengurangan (18 digit bulat).');
        }

        $whole = (int) $wholeA - (int) $wholeB;
        $cents = $centsA - $centsB;

        if ($cents < 0) {
            $whole--;
            $cents += 100;
        }

        return $whole.'.'.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Nominal pembayaran masukan: HANYA string (int ditolak supaya `1e3` atau float tidak lolos lewat JSON), cocok
     * {@see self::PRICE_PATTERN} dan lebih dari nol. Hasil "x.yy". MURNI (nol kueri), dipanggil penulis DI LUAR transaksi.
     *
     * @throws PurchaseOrderPaymentException `amount_invalid`
     */
    public static function normalizeAmount(mixed $value): string
    {
        if (! is_string($value) || preg_match(self::PRICE_PATTERN.'D', $value) !== 1) {
            throw PurchaseOrderPaymentException::amountInvalid();
        }

        $cents = self::cents($value);

        if ($cents <= 0) {
            throw PurchaseOrderPaymentException::amountInvalid();
        }

        return self::fromCents($cents);
    }

    /**
     * Teks Rupiah untuk pesan galat, SAMA dengan `formatRupiahExact` klien: "Rp 400", "Rp 1.000.000", "Rp 0,05" (titik ribuan; koma dan dua
     * angka sen HANYA bila sen bukan 00). Tanpa `number_format` dan float. Default arsitek menunggu konfirmasi pemilik (MINOR-3).
     *
     * @throws InvalidArgumentException bila bukan nilai uang sah
     */
    public static function formatRupiah(string $value): string
    {
        [$whole, $cents] = self::splitMoney($value);

        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return $cents === 0 ? 'Rp '.$grouped : 'Rp '.$grouped.','.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{0: string, 1: int} rupiah tanpa nol di depan, sen
     *
     * @throws InvalidArgumentException
     */
    private static function splitMoney(string $value): array
    {
        if (preg_match(self::MONEY_PATTERN, $value, $match) !== 1) {
            throw new InvalidArgumentException('Nilai uang tidak sah: harus bilangan tanpa tanda dengan paling banyak dua desimal.');
        }

        return [ltrim($match[1], '0') ?: '0', (int) str_pad($match[2] ?? '', 2, '0')];
    }

    /**
     * Total baris = harga satuan x jumlah, dalam sen lalu string desimal.
     */
    public static function lineTotal(string $unitPrice, int $quantity): string
    {
        return self::fromCents(self::cents($unitPrice) * $quantity);
    }

    /**
     * Urutan kunci baku: id huruf kecil, `SORT_STRING` (G-125). SATU definisi untuk Writer dan Lifecycle. Dipakai juga
     * untuk id BARIS PO (`purchase_order_items.id`, kunci utama; 6.6a) walau namanya `...AssetIds`: urutannya sama.
     *
     * @param  array<int|string, mixed>  $assetIds
     * @return list<string>
     */
    public static function sortedAssetIds(array $assetIds): array
    {
        $ids = array_values(array_unique(array_map(fn (mixed $id): string => strtolower((string) $id), $assetIds)));
        sort($ids, SORT_STRING);

        return $ids;
    }

    /**
     * Baris masukan menjadi daftar bersih terurut menurut id aset (urutan kunci dan urutan sisip). Pertahanan
     * kedua di balik FormRequest: pelanggaran = {@see PurchaseOrderException::invalidInput()}.
     *
     * @param  array<int, mixed>  $items
     * @return list<array{asset_id: string, unit_price: string, quantity: int, note: string|null}>
     *
     * @throws PurchaseOrderException
     */
    public static function normalizeItems(array $items): array
    {
        if (count($items) < self::MIN_ITEMS || count($items) > self::MAX_ITEMS) {
            throw PurchaseOrderException::invalidInput('jumlah baris harus '.self::MIN_ITEMS.' sampai '.self::MAX_ITEMS);
        }

        $rows = [];

        foreach ($items as $item) {
            $assetId = is_array($item) && is_string($item['asset_id'] ?? null) ? strtolower($item['asset_id']) : '';
            $price = is_array($item) && (is_string($item['unit_price'] ?? null) || is_int($item['unit_price'] ?? null)) ? (string) $item['unit_price'] : '';
            $quantity = is_array($item) ? ($item['quantity'] ?? 1) : null;
            $note = is_array($item) && is_string($item['note'] ?? null) ? trim($item['note']) : null;

            if ($assetId === '' || isset($rows[$assetId])) {
                throw PurchaseOrderException::invalidInput('aset kosong atau ganda');
            }

            if (preg_match(self::PRICE_PATTERN, $price) !== 1) {
                throw PurchaseOrderException::invalidInput('harga satuan tidak sah');
            }

            if (! is_int($quantity) && ! (is_string($quantity) && ctype_digit($quantity))) {
                throw PurchaseOrderException::invalidInput('jumlah harus bilangan bulat');
            }

            $quantity = (int) $quantity;

            if ($quantity < self::QUANTITY_MIN || $quantity > self::QUANTITY_MAX) {
                throw PurchaseOrderException::invalidInput('jumlah harus '.self::QUANTITY_MIN.' sampai '.self::QUANTITY_MAX);
            }

            $rows[$assetId] = ['asset_id' => $assetId, 'unit_price' => self::fromCents(self::cents($price)), 'quantity' => $quantity, 'note' => $note === '' ? null : $note];
        }

        $ordered = [];

        foreach (self::sortedAssetIds(array_keys($rows)) as $id) {
            $ordered[] = $rows[$id];
        }

        return $ordered;
    }
}
