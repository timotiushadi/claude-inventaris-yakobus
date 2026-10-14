<?php

namespace App\Http\Controllers\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\SaveAssetDraftRequest;
use App\Models\AssetDraft;
use App\Models\MasterItem;
use App\Models\Partner;
use App\Models\Tenant;
use App\Support\Assets\AssetDraftRules;
use App\Support\Assets\AssetWizardOptions;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Invoice\InvoiceFiles;
use App\Support\Transfers\GrantDraftSummary;
use App\Support\Transfers\InterTenantGrantReceiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-C02 Daftar Draft Aset (`asset_drafts`) dan SCR-C04 Catat Aset — Input
 * Tunggal (`asset_create`), checkpoint 4.2a. Wizard dan draft satu kontroler:
 * setiap isian wizard tersimpan sebagai draft dulu (DD-25), finalisasi ada di
 * {@see AssetFinalizationController}.
 *
 * Wewenang: `asset.manage` untuk wizard, ditambah `asset.bulk-draft` untuk
 * draft ("Input massal / draft aset", PRD-10). Pemegang keduanya sama (Admin,
 * Inventaris, Sie Sarpras). Draft terlihat bagi seluruh pemegang wewenang di
 * tenant yang sama -- SCR-C02 menampilkan kolom "dibuat oleh". Draft tenant
 * lain tidak ditemukan (404) karena binding rute lewat `TenantScope`.
 *
 * Foto draft disimpan di disk `public` di bawah `asset-drafts/{id}`; saat
 * finalisasi dipindah ke folder aset. Membuang draft menghapus fotonya.
 *
 * Draft PENERIMA HIBAH (`grant_transfer_id`, checkpoint 5.6b) lahir dari tombol Terima, bukan dari
 * sini. Simpan membuang isian nilai/tanggal/umur/sumber/Input Massal dan mempertahankan penanda
 * hibah; membuang draft lewat {@see InterTenantGrantReceiver::discardDraft()} agar `to_draft_id`
 * di Buku ikut dikosongkan.
 */
class AssetDraftController extends Controller
{
    public function __construct(
        protected AssetWizardOptions $options,
        protected InvoiceFiles $invoiceFiles,
        protected InterTenantGrantReceiver $receiver,
        protected GrantDraftSummary $grantSummary,
    ) {}

    public function index(): Response
    {
        $drafts = AssetDraft::query()->with(['item.category.parent', 'creator', 'grantTransfer'])->latest()->get();
        $codes = Tenant::query()->withTrashed()->pluck('code', 'id');
        $staleBefore = now()->subMonthsNoOverflow(AssetDraft::STALE_AFTER_MONTHS);

        return Inertia::render('assets/drafts/index', [
            'drafts' => $drafts->map(fn (AssetDraft $draft): array => [
                'id' => $draft->id,
                'item_name' => $draft->item?->name,
                'name_note' => $draft->payload['name_note'] ?? null,
                'quantity' => isset($draft->payload['quantity']) ? (int) $draft->payload['quantity'] : null,
                'category' => $draft->item === null ? null : $this->categoryPath($draft->item),
                'created_by' => $draft->creator?->name,
                'created_at' => $draft->created_at?->toDateString(),
                'age_days' => (int) $draft->created_at?->startOfDay()->diffInDays(now()->startOfDay()),
                'is_stale' => $draft->created_at !== null && $draft->created_at->lt($staleBefore),
                // Draft penerima hibah (5.6b): kode tenant asal dari Buku; null untuk draft biasa.
                'grant_from' => $draft->isGrant() ? ($draft->grantTransfer === null ? '' : (string) $codes->get($draft->grantTransfer->from_tenant_id)) : null,
            ])->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->wizard($request, null, false);
    }

    /**
     * SCR-C05 Input Massal: wizard yang sama dengan Input Tunggal ditambah
     * jumlah unit dan rincian per unit.
     */
    public function createBulk(Request $request): Response
    {
        return $this->wizard($request, null, true);
    }

    public function edit(Request $request, AssetDraft $draft): Response
    {
        return $this->wizard($request, $draft, isset($draft->payload['quantity']));
    }

    public function store(SaveAssetDraftRequest $request): RedirectResponse
    {
        $draft = new AssetDraft(['payload' => [], 'created_by' => Auth::id()]);
        $draft->save();

        return $this->saveAndRedirect($request, $draft);
    }

    public function update(SaveAssetDraftRequest $request, AssetDraft $draft): RedirectResponse
    {
        return $this->saveAndRedirect($request, $draft);
    }

    public function destroy(AssetDraft $draft): RedirectResponse
    {
        if ($draft->isGrant()) {
            $discarded = false;
            $written = ConcurrencyFailure::attempt(
                'asset_draft.discard_grant',
                ['draft_id' => $draft->id],
                function () use ($draft, &$discarded): void {
                    $discarded = $this->receiver->discardDraft($draft);
                },
            );

            if (! $written) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.inter_tenant_grant.flash.concurrency_retry')]);

                return back(303, fallback: route('assets.drafts.index'));
            }

            // Draft sudah difinalkan/dibuang lebih dulu (balapan dengan Finalkan): folder fotonya mungkin sudah
            // dipindah ke aset, jadi TIDAK disentuh.
            if (! $discarded) {
                Inertia::flash('toast', ['type' => 'info', 'message' => __('ui.asset_drafts.flash.already_gone')]);

                return to_route('assets.drafts.index');
            }

            Storage::disk('public')->deleteDirectory('asset-drafts/'.$draft->id);
        } else {
            Storage::disk('public')->deleteDirectory('asset-drafts/'.$draft->id);
            $draft->delete();
        }

        $this->invoiceFiles->releaseIfUnused($draft->payload['invoice_path'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_drafts.flash.discarded')]);

        return to_route('assets.drafts.index');
    }

    protected function wizard(Request $request, ?AssetDraft $draft, bool $bulk = false): Response
    {
        $disk = Storage::disk('public');
        $payload = $draft === null ? null : $draft->payload;

        if ($payload !== null) {
            $payload['photos'] = array_map(fn (array $photo): array => [
                ...$photo,
                'url' => $disk->url($photo['path']),
            ], $payload['photos'] ?? []);
        }

        $options = $this->options->toArray();

        return Inertia::render('assets/create', [
            ...$options,
            // Ruangan awal dari tombol "Tambah Aset di Ruangan Ini" di SCR-D02 (5.7): hanya Input Tunggal baru, dan hanya bila
            // `?location_id=` ada di pilihan ruangan wizard (daftar yang sama dengan `rooms` di atas); selain itu null.
            'preset_location_id' => $draft === null && ! $bulk ? $this->presetLocation($request->query('location_id'), $options['rooms']) : null,
            'draft' => $draft === null ? null : ['id' => $draft->id, 'payload' => $payload, 'grant' => $this->grantSummary->for($draft)],
            'today' => now()->toDateString(),
            'canAddItemType' => Gate::forUser($request->user())->allows('master.item-type.create'),
            'canAddPartner' => Gate::forUser($request->user())->allows('manage', Partner::class),
            'bulk' => $bulk,
            'maxUnits' => AssetDraftRules::MAX_UNITS,
            'maxPhotos' => AssetDraftRules::MAX_PHOTOS,
            'taxGroups' => array_map(fn (TaxGroup $group): string => $group->value, TaxGroup::cases()),
        ]);
    }

    /**
     * @param  array<int, array{id: string, label: string}>  $rooms
     */
    protected function presetLocation(mixed $raw, array $rooms): ?string
    {
        if (! is_string($raw) || ! Str::isUuid($raw)) {
            return null;
        }

        $id = strtolower($raw);

        return in_array($id, array_column($rooms, 'id'), true) ? $id : null;
    }

    protected function saveAndRedirect(SaveAssetDraftRequest $request, AssetDraft $draft): RedirectResponse
    {
        $payload = $request->safe()->except(['photos', 'remove_photos', 'primary_photo', 'intent']);

        // Draft penerima hibah: isian nilai, tanggal perolehan, umur, kelompok pajak, nota, Mitra, Donatur, dan
        // Input Massal DIABAIKAN (nilai datang dari GiftValuationResolver saat finalisasi); penanda hibah
        // dipertahankan dari payload draft (dijaga server, bukan isian petugas).
        if ($draft->isGrant()) {
            $payload = Arr::except($payload, InterTenantGrantReceiver::IGNORED_PAYLOAD_KEYS);

            foreach (InterTenantGrantReceiver::PAYLOAD_MARKERS as $marker) {
                if (isset($draft->payload[$marker])) {
                    $payload[$marker] = $draft->payload[$marker];
                }
            }

            $payload['acquisition_source'] = AcquisitionSource::HibahAntarTenant->value;
        }
        $payload['custom_fields'] = array_filter(
            (array) ($payload['custom_fields'] ?? []),
            fn (mixed $value): bool => $value !== null && $value !== '',
        );
        $payload['photos'] = $this->photos($request, $draft);

        // Input Massal: jumlah unit disimpan sebagai bilangan dan rincian
        // dipangkas sebesar jumlahnya; Input Tunggal tidak membawa keduanya.
        if (isset($payload['quantity'])) {
            $payload['quantity'] = (int) $payload['quantity'];
            $payload['bulk_units'] = array_slice(array_values((array) ($payload['bulk_units'] ?? [])), 0, $payload['quantity']);
        } else {
            unset($payload['quantity'], $payload['bulk_units']);
        }

        // Berkas invoice datang dari alur invoice (SCR-C07/C08), bukan dari
        // isian wizard: tetap terbawa saat draft disunting (BR-116).
        if (isset($draft->payload['invoice_path'])) {
            $payload['invoice_path'] = $draft->payload['invoice_path'];
        }

        $draft->payload = $payload;
        $draft->master_item_id = MasterItem::query()->whereKey($payload['master_item_id'] ?? null)->value('id');
        $draft->save();

        if ($request->wantsToFinalize()) {
            return to_route('assets.drafts.finalize.show', $draft);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_drafts.flash.saved')]);

        return to_route('assets.drafts.index');
    }

    /**
     * Foto lama dikurangi yang dibuang, ditambah unggahan baru. Tepat satu foto
     * menjadi utama: pilihan petugas bila masih ada, selain itu foto pertama.
     *
     * @return list<array{path: string, is_primary: bool}>
     */
    protected function photos(SaveAssetDraftRequest $request, AssetDraft $draft): array
    {
        $disk = Storage::disk('public');
        $removed = (array) $request->validated('remove_photos', []);
        $paths = [];
        $primary = null;

        foreach ($draft->payload['photos'] ?? [] as $photo) {
            if (in_array($photo['path'], $removed, true)) {
                $disk->delete($photo['path']);

                continue;
            }

            $paths[] = $photo['path'];
        }

        /** @var array<int, UploadedFile> $uploads */
        $uploads = (array) $request->file('photos', []);

        foreach ($uploads as $index => $file) {
            $stored = $file->store('asset-drafts/'.$draft->id, 'public');

            if ($stored === false) {
                continue;
            }

            if ($request->validated('primary_photo') === 'new:'.$index) {
                $primary = $stored;
            }

            $paths[] = $stored;
        }

        // Lebih dari batas: sisanya dibuang dari disk juga, supaya tidak ada
        // berkas yatim yang tidak dirujuk draft mana pun.
        $disk->delete(array_slice($paths, AssetDraftRules::MAX_PHOTOS));
        $paths = array_slice($paths, 0, AssetDraftRules::MAX_PHOTOS);
        $primary ??= $request->validated('primary_photo');

        if (! in_array($primary, $paths, true)) {
            $primary = $paths[0] ?? null;
        }

        return array_map(fn (string $path): array => ['path' => $path, 'is_primary' => $path === $primary], $paths);
    }

    protected function categoryPath(MasterItem $item): string
    {
        $category = $item->category;

        return $category->parent?->code.' · '.$category->parent?->name.' › '.$category->name;
    }
}
