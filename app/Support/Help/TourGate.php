<?php

namespace App\Support\Help;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Gerbang tur pengenalan (ADR-0014): SATU-SATUNYA tempat memutuskan tur dan
 * langkah mana yang boleh dilihat pengguna. Pembatasan hanya lewat kapabilitas
 * tenant aktif ({@see AbilityResolver}); tidak ada pemeriksaan peran di React
 * dan tidak ada query tambahan di luar memo kapabilitas request ini.
 *
 * Tur dengan nol langkah yang terlihat dianggap tidak ada, supaya tombol
 * Bantuan tidak muncul di layar yang tidak punya apa-apa untuk ditunjukkan.
 *
 * @phpstan-import-type MergedTour from TourCatalog
 * @phpstan-import-type MergedStep from TourCatalog
 */
class TourGate
{
    public function __construct(
        private readonly TourCatalog $catalog,
        private readonly AbilityResolver $abilities,
    ) {}

    /**
     * Tur pengenalan untuk satu nama rute yang boleh dilihat pengguna.
     *
     * @return list<array{id: string, title: string}>
     */
    public function introFor(User $user, string $routeName): array
    {
        $list = [];

        foreach ($this->catalog->intro() as $tour) {
            if (! in_array($routeName, $tour['routes'], true) || $this->visibleSteps($user, $tour) === []) {
                continue;
            }

            $list[] = ['id' => $tour['id'], 'title' => $tour['title']];
        }

        return $list;
    }

    /**
     * Isi satu tur untuk klien: hanya langkah yang lolos kapabilitas, sasaran
     * selalu berbentuk `{desktop, mobile}`. Null bila id tidak dikenal atau
     * pengguna tidak melihat satu langkah pun (jadi 404, bukan 403).
     *
     * @return array{id: string, title: string, steps: list<array{id: string, target: array{desktop: string|null, mobile: string|null}, title: string, body: string}>}|null
     */
    public function payload(User $user, string $id): ?array
    {
        $tour = $this->catalog->intro()[$id] ?? null;

        if ($tour === null) {
            return null;
        }

        $steps = $this->visibleSteps($user, $tour);

        if ($steps === []) {
            return null;
        }

        return [
            'id' => $tour['id'],
            'title' => $tour['title'],
            'steps' => array_map(fn (array $step): array => [
                'id' => $step['id'],
                'target' => $step['target'],
                'title' => $step['title'],
                'body' => $step['body'],
            ], $steps),
        ];
    }

    /**
     * Langkah yang lolos. Kosong bila pengguna tidak memegang kapabilitas tur.
     *
     * @param  MergedTour  $tour
     * @return list<MergedStep>
     */
    private function visibleSteps(User $user, array $tour): array
    {
        if (! $this->abilities->has($user, $tour['capability'])) {
            return [];
        }

        return array_values(array_filter(
            $tour['steps'],
            fn (array $step): bool => $step['capability'] === null || $this->abilities->has($user, $step['capability']),
        ));
    }
}
