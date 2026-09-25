<?php

namespace App\Support\MasterData;

use App\Models\MasterConsumableKeyword;
use App\Models\MasterItem;

/**
 * Pemeriksa nama Jenis Barang (SCR-L04, keputusan 3.3-D1, 3.3b-B, BR-02,
 * BR-178). Dua tingkat:
 *
 * - **Persis** -- ditolak. Sama setelah huruf dikecilkan dan seluruh spasi
 *   dibuang, dalam tenant aktif + Sub-kategori yang sama.
 * - **Mirip** dan **kata kunci habis pakai** -- peringatan lunak saja;
 *   keputusan akhir tetap manusia (BR-178). Mirip diperiksa di seluruh
 *   Sub-kategori tenant aktif: sama setelah dibersihkan (huruf, spasi, tanda
 *   baca, urutan kata) atau selisih huruf (Levenshtein) kecil. Ambang selisih
 *   -- usulan, bukan dari dokumen -- 2 bila nama yang lebih pendek >= 6 huruf,
 *   1 bila >= 4, selain itu hanya yang sama persis setelah dibersihkan.
 *
 * Pencarian dilakukan di PHP atas Jenis Barang tenant aktif (tiap tenant
 * hanya ratusan baris), karena aturannya tidak dapat dinyatakan sebagai
 * kolom yang seragam di MySQL dan SQLite.
 */
class ItemNameChecker
{
    /** Batas jumlah nama mirip yang ditampilkan di peringatan. */
    public const MAX_SIMILAR = 5;

    /**
     * Kunci perbandingan "persis": huruf kecil, tanpa spasi apa pun.
     */
    public function exactKey(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $name));
    }

    /**
     * Jenis Barang lain di Sub-kategori yang sama dengan nama persis sama.
     */
    public function findExact(string $name, string $categoryId, ?string $ignoreId = null): ?MasterItem
    {
        $key = $this->exactKey($name);

        return MasterItem::query()
            ->where('master_category_id', $categoryId)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->get()
            ->first(fn (MasterItem $item): bool => $this->exactKey($item->name) === $key);
    }

    /**
     * Peringatan lunak untuk nama ini; kosong bila tidak ada.
     *
     * @return array{similar: list<array{name: string, path: string}>, keywords: list<string>}
     */
    public function warnings(string $name, ?string $ignoreId = null): array
    {
        return [
            'similar' => $this->similarItems($name, $ignoreId),
            'keywords' => $this->matchedKeywords($name),
        ];
    }

    /**
     * @param  array{similar: list<array{name: string, path: string}>, keywords: list<string>}  $warnings
     */
    public function hasWarnings(array $warnings): bool
    {
        return $warnings['similar'] !== [] || $warnings['keywords'] !== [];
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function similarItems(string $name, ?string $ignoreId): array
    {
        $tokens = $this->tokens($name);
        $sorted = $this->sortedKey($tokens);
        $plain = implode(' ', $tokens);

        $similar = [];

        $items = MasterItem::query()
            ->with('category.parent')
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->orderBy('name')
            ->get();

        foreach ($items as $item) {
            $otherTokens = $this->tokens($item->name);
            $otherPlain = implode(' ', $otherTokens);

            $isSimilar = $this->sortedKey($otherTokens) === $sorted
                || $this->levenshtein($plain, $otherPlain) <= $this->threshold($plain, $otherPlain);

            if (! $isSimilar) {
                continue;
            }

            $category = $item->category;
            $similar[] = [
                'name' => $item->name,
                'path' => $category->parent?->code.' · '.$category->parent?->name.' › '.$category->name,
            ];

            if (count($similar) === self::MAX_SIMILAR) {
                break;
            }
        }

        return $similar;
    }

    /**
     * Kata kunci habis pakai yang aktif (BR-178), urut abjad. Dipakai
     * pemanggil yang memeriksa banyak nama sekaligus, supaya daftar dibaca
     * sekali saja.
     *
     * @return list<string>
     */
    public function activeKeywords(): array
    {
        return array_values(MasterConsumableKeyword::query()->where('is_active', true)->orderBy('keyword')->pluck('keyword')
            ->map(fn (mixed $keyword): string => (string) $keyword)->all());
    }

    /**
     * Kata kunci aktif yang muncul sebagai kata utuh (berurutan) di nama.
     *
     * @param  list<string>|null  $keywords  daftar dari {@see activeKeywords()}; null = baca sekarang
     * @return list<string>
     */
    public function matchedKeywords(string $name, ?array $keywords = null): array
    {
        $nameTokens = $this->tokens($name);
        $matched = [];

        foreach ($keywords ?? $this->activeKeywords() as $keyword) {
            $keywordTokens = $this->tokens((string) $keyword);

            if ($keywordTokens !== [] && $this->containsSequence($nameTokens, $keywordTokens)) {
                $matched[] = (string) $keyword;
            }
        }

        return $matched;
    }

    /**
     * @param  list<string>  $haystack
     * @param  list<string>  $needle
     */
    private function containsSequence(array $haystack, array $needle): bool
    {
        $length = count($needle);

        for ($start = 0; $start + $length <= count($haystack); $start++) {
            if (array_slice($haystack, $start, $length) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kata-kata huruf kecil; tanda baca dan spasi memisahkan.
     *
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Kunci "sama setelah dibersihkan": kata diurutkan, jadi urutan kata dan
     * tanda baca tidak berpengaruh.
     *
     * @param  list<string>  $tokens
     */
    private function sortedKey(array $tokens): string
    {
        sort($tokens);

        return implode(' ', $tokens);
    }

    private function threshold(string $a, string $b): int
    {
        $shorter = min(mb_strlen($a), mb_strlen($b));

        return match (true) {
            $shorter >= 6 => 2,
            $shorter >= 4 => 1,
            default => 0,
        };
    }

    /**
     * Levenshtein aman multibyte (PHP `levenshtein()` menghitung byte).
     */
    private function levenshtein(string $a, string $b): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);

        if ($a === []) {
            return count($b);
        }

        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];

            foreach ($b as $j => $charB) {
                $current[] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($charA === $charB ? 0 : 1),
                );
            }

            $previous = $current;
        }

        return $previous[count($b)];
    }
}
