<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveItemRequest;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Support\MasterData\ItemNameChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * SCR-L04 Jenis Barang per tenant -- FR-01, BR-01, BR-10, checkpoint 3.3b.
 * Tampil di pohon SCR-L01 (`CategoryController::index`); kontroler ini hanya
 * menulis.
 *
 * Tambah dan ganti nama: `master.item-type.create` (Admin dan Inventaris,
 * 3.3b-A). Nonaktifkan dan buang: `master.other.manage` (Admin saja).
 * Jenis Barang milik tenant lain tidak ditemukan (404) karena binding rute
 * lewat `TenantScope`.
 *
 * Peringatan lunak (nama mirip, kata kunci habis pakai; BR-178) tidak
 * menyimpan apa pun pada pengiriman pertama: peringatannya dikirim kembali
 * lewat flash `item_warnings`, dan form mengirim ulang dengan `confirm_name`
 * berisi nama yang sama sebagai tanda "Tetap simpan". Mengubah nama sesudah
 * peringatan membatalkan konfirmasi. Nama persis sama ditolak di
 * {@see SaveItemRequest}, tanpa jalan pintas.
 *
 * Tombol Tambah Jenis Barang di wizard Catat Aset (SCR-C04, H-34, checkpoint
 * 4.2a) memakai aturan yang sama lewat {@see storeFromWizard()}; bedanya
 * hanya tujuan kembali -- wizard, bukan pohon kategori -- dan id Jenis Barang
 * baru di-flash sebagai `created_item` supaya langsung terpilih.
 */
class ItemController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected ItemNameChecker $checker,
    ) {}

    public function store(SaveItemRequest $request, MasterCategory $subcategory): RedirectResponse
    {
        $this->create($request, $subcategory);

        return to_route('master-data.categories.index');
    }

    /**
     * Tambah Jenis Barang dari wizard Catat Aset (SCR-C04, H-34). Aturan sama
     * dengan {@see store()}; kembali ke wizard dan mem-flash `created_item`
     * supaya Jenis Barang baru langsung terpilih.
     */
    public function storeFromWizard(SaveItemRequest $request, MasterCategory $subcategory): RedirectResponse
    {
        $item = $this->create($request, $subcategory);

        if ($item !== null) {
            Inertia::flash('created_item', ['id' => $item->id, 'subcategory_id' => $subcategory->id]);
        }

        return back();
    }

    public function update(SaveItemRequest $request, MasterItem $item): RedirectResponse
    {
        $name = (string) $request->validated('name');

        if ($name !== $item->name && $this->warned($request, $name, $item->id)) {
            return to_route('master-data.categories.index');
        }

        $item->update(array_filter(
            ['name' => $name, 'is_active' => $request->validated('is_active')],
            fn (mixed $value): bool => $value !== null,
        ));
        $this->flashSaved();

        return to_route('master-data.categories.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(MasterItem::class, $request->ids(), 'name');

        return to_route('master-data.categories.index');
    }

    /**
     * Simpan Jenis Barang baru, atau null bila peringatan lunak sudah di-flash
     * dan menunggu konfirmasi "Tetap simpan".
     */
    private function create(SaveItemRequest $request, MasterCategory $subcategory): ?MasterItem
    {
        abort_if($subcategory->isParent(), 404);

        if (! $subcategory->is_active) {
            throw ValidationException::withMessages(['name' => __('validation.custom.item_name.inactive_category')]);
        }

        $name = (string) $request->validated('name');

        if ($this->warned($request, $name, null)) {
            return null;
        }

        $item = MasterItem::query()->create(['master_category_id' => $subcategory->id, 'name' => $name, 'is_active' => true]);
        $this->flashSaved();

        return $item;
    }

    /**
     * True bila ada peringatan yang belum dikonfirmasi; peringatannya sudah
     * di-flash dan pemanggil tidak boleh menyimpan.
     */
    private function warned(SaveItemRequest $request, string $name, ?string $ignoreId): bool
    {
        $warnings = $this->checker->warnings($name, $ignoreId);

        if (! $this->checker->hasWarnings($warnings) || $request->validated('confirm_name') === $name) {
            return false;
        }

        Inertia::flash('item_warnings', [...$warnings, 'name' => $name]);

        return true;
    }
}
