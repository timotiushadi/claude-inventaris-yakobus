<?php

namespace App\Http\Controllers;

use App\Contracts\Task\TaskProvider;
use App\Models\FollowUpItem;
use App\Models\User;
use App\Support\Menu\MenuBuilder;
use App\Support\Task\FixtureTaskProvider;
use App\Support\Task\TaskComposer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-B02 — Tugas Saya (FR-05, FR-13, FR-15, FR-16; BR-122), checkpoint 2.12.
 * Susunan kategori per role diputuskan {@see TaskComposer}; kontroler ini
 * hanya menerjemahkannya jadi props Inertia dan menambahkan tautan per baris
 * (graceful-degrade `Route::has()`, pola sama {@see DashboardController}).
 *
 * Tidak ada Level 2/3 maupun deferred prop di sini -- Tugas Saya adalah satu
 * daftar penuh, bukan ringkasan bertingkat seperti Dashboard, jadi seluruh
 * isinya dikirim langsung.
 *
 * Rute `tasks.index` sendiri sudah digate `can:task.view` (lihat
 * `routes/web.php`) -- Bendahara/Sekretariat/Romo tidak pernah sampai ke
 * method ini, berakhir di SCR-A06 (AC-09, N-01), bukan menerima payload
 * kosong dari sini.
 *
 * `usingFixtureData` dihitung sendiri di sini (bukan lewat shared prop) --
 * halaman ini tidak berbagi kunci prop bersama apa pun di
 * `HandleInertiaRequests`, jadi caveat penggabungan dangkal Inertia yang
 * berlaku di `DashboardController` tidak relevan di sini; tetap dihitung
 * ulang untuk konsistensi pola dengan Dashboard.
 */
class TasksController extends Controller
{
    /**
     * Nama rute untuk layar tempat setiap kategori pekerjaan dilanjutkan.
     * **Perkiraan**, mengikuti konvensi yang sudah berjalan (pola sama
     * {@see MenuBuilder}) -- checkpoint yang membangun
     * modul itu wajib menyesuaikan bila nama rute sungguhannya berbeda.
     * `Route::has()` menahannya sendiri sampai itu terjadi.
     *
     * @var array<string, string>
     */
    private const CATEGORY_ROUTES = [
        'asset_draft' => 'assets.drafts.index',
        'audit_session' => 'audits.index',
        'audit_finding' => 'audits.findings.index',
        'follow_up' => 'follow-ups.index',
        'po_signature' => 'purchase-orders.index',
    ];

    /**
     * Gerbang tautan per kategori (6.10b, Q-E3 = A, DA-6.10b-3): tautan hanya bagi yang lolos Policy layar tujuannya. Pemegang tanpa
     * wewenang tetap melihat butirnya (isi fixture, C51) tetapi tanpa tautan, bukan tautan menuju 403.
     *
     * @var array<string, array{0: string, 1: class-string}>
     */
    private const CATEGORY_GATES = [
        'follow_up' => ['viewAny', FollowUpItem::class],
    ];

    public function __construct(
        protected TaskComposer $composer,
        protected TaskProvider $provider,
    ) {}

    public function index(Request $request): Response
    {
        $role = $this->composer->role($request->user());
        $result = $this->composer->items($role);

        $items = array_map(fn (array $item): array => [
            ...$item,
            'href' => $this->hrefForCategory($item['category'], $request->user()),
        ], $result['items']);

        return Inertia::render('tasks', [
            'task' => [
                'role' => $role,
                'usingFixtureData' => $this->provider instanceof FixtureTaskProvider,
                'items' => $items,
                'total' => $result['total'],
            ],
        ]);
    }

    private function hrefForCategory(string $category, User $user): ?string
    {
        $routeName = self::CATEGORY_ROUTES[$category] ?? null;

        if ($routeName === null || ! Route::has($routeName)) {
            return null;
        }

        if (isset(self::CATEGORY_GATES[$category]) && ! $user->can(...self::CATEGORY_GATES[$category])) {
            return null;
        }

        return route($routeName, absolute: false);
    }
}
