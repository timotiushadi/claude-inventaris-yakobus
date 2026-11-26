<?php

use App\Enums\InterTenantTransferType;
use App\Http\Controllers\Assets\AssetChildItemController;
use App\Http\Controllers\Assets\AssetChildItemSettlementController;
use App\Http\Controllers\Assets\AssetChildItemStatusController;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Assets\AssetDraftController;
use App\Http\Controllers\Assets\AssetEditController;
use App\Http\Controllers\Assets\AssetFinalizationController;
use App\Http\Controllers\Assets\AssetGrantController;
use App\Http\Controllers\Assets\AssetImportController;
use App\Http\Controllers\Assets\AssetInvoiceController;
use App\Http\Controllers\Assets\AssetLoanController;
use App\Http\Controllers\Assets\AssetLoanReturnController;
use App\Http\Controllers\Assets\AssetMaintenanceController;
use App\Http\Controllers\Assets\AssetMaintenanceScheduleController;
use App\Http\Controllers\Assets\AssetStatusController;
use App\Http\Controllers\Assets\AssetStickerController;
use App\Http\Controllers\Assets\AssetTransferCancellationController;
use App\Http\Controllers\Assets\AssetTransferController;
use App\Http\Controllers\Auth\TenantSelectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Help\TourController;
use App\Http\Controllers\LocationCharacteristicController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\Maintenance\FollowUpController;
use App\Http\Controllers\Maintenance\MaintenanceRecommendationController;
use App\Http\Controllers\Maintenance\StatusProposalListController;
use App\Http\Controllers\MasterData\BorrowerController;
use App\Http\Controllers\MasterData\CategoryController;
use App\Http\Controllers\MasterData\ConsumableKeywordController;
use App\Http\Controllers\MasterData\CustomFieldController;
use App\Http\Controllers\MasterData\DivisionController;
use App\Http\Controllers\MasterData\DonorController;
use App\Http\Controllers\MasterData\ItemController;
use App\Http\Controllers\MasterData\MainLocationController;
use App\Http\Controllers\MasterData\PartnerController;
use App\Http\Controllers\MasterData\StatusController;
use App\Http\Controllers\MasterData\TaxGroupController;
use App\Http\Controllers\MasterData\TransferReasonController;
use App\Http\Controllers\MasterData\UnitController;
use App\Http\Controllers\MasterData\WorkTypeController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\Movements\BulkTransferController;
use App\Http\Controllers\Movements\GrantController;
use App\Http\Controllers\Movements\IncomingGrantController;
use App\Http\Controllers\Movements\LoanController;
use App\Http\Controllers\Movements\MovementController;
use App\Http\Controllers\Movements\TransferLedgerController;
use App\Http\Controllers\PurchaseOrders\PurchaseOrderController;
use App\Http\Controllers\PurchaseOrders\PurchaseOrderDocumentController;
use App\Http\Controllers\PurchaseOrders\PurchaseOrderPaymentController;
use App\Http\Controllers\PurchaseOrders\PurchaseOrderScanController;
use App\Http\Controllers\PurchaseOrders\PurchaseOrderScreenController;
use App\Http\Controllers\PurchaseOrders\StatusProposalController;
use App\Http\Controllers\PurchaseOrders\StatusProposalPhotoController;
use App\Http\Controllers\PurchaseOrders\WorkSessionController;
use App\Http\Controllers\QrRoomController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\Scan\ScanController;
use App\Http\Controllers\TasksController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserRoleController;
use App\Models\FollowUpItem;
use App\Models\InterTenantTransfer;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\VendorStatusProposal;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantReceiver;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Route;

// Root diarahkan langsung ke SCR-A01 Login — tidak ada lagi halaman welcome
// bawaan starter kit. Middleware `guest` di route `login` (Fortify) yang
// melempar pengguna yang sudah masuk ke `fortify.home` (SCR-A02).
Route::redirect('/', '/login')->name('home');

// Parameter `{grant}` (SCR-F12, checkpoint 5.6a) HANYA terikat ke catatan Buku jenis Hibah milik tenant ASAL
// (tenant aktif = from_tenant_id). Tenant tujuan dan tenant ketiga tidak dapat me-resolve: 404, bukan 403
// (ADR-0012 butir 5, BR-145). Binding berjalan SEBELUM alias `tenant` (RequireTenantContext), jadi tanpa tenant aktif
// pengikat sendiri mengalihkan ke pemilihan tenant, sama dengan alias itu (bukan galat konteks).
Route::bind('grant', function (string $value): InterTenantTransfer {
    $context = app(TenantContext::class);

    if (! $context->has()) {
        throw new HttpResponseException(redirect()->route('tenant.selection'));
    }

    return InterTenantTransfer::query()
        ->where('type', InterTenantTransferType::Hibah->value)
        ->where('from_tenant_id', $context->id())
        ->whereKey($value)
        ->firstOrFail();
});

// Parameter `{incoming}` (SCR-F13 Terima Hibah, checkpoint 5.6b) HANYA terikat ke catatan Buku jenis Hibah yang
// MENUJU tenant aktif (to_tenant_id), dicari lewat `transfer_number` (kunci putih sisi tujuan; id Buku tidak
// pernah dikirim ke tujuan). Nama parameter SENGAJA bukan `{grant}`: pengikat itu global dan hanya mencari sisi ASAL.
// Tenant asal, tenant ketiga, Pinjam, dan nomor asing = 404. Tanpa tenant aktif mengalihkan ke pemilihan tenant.
Route::bind('incoming', function (string $value): InterTenantTransfer {
    if (! app(TenantContext::class)->has()) {
        throw new HttpResponseException(redirect()->route('tenant.selection'));
    }

    return app(InterTenantGrantReceiver::class)->findIncoming($value) ?? abort(404);
});

Route::middleware(['auth'])->group(function () {
    Route::get('tenant-select', [TenantSelectionController::class, 'index'])->name('tenant.selection');
    Route::post('tenant-select', [TenantSelectionController::class, 'store'])->name('tenant.selection.store');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('tenant');

    // Tur panduan (jalur H, ADR-0014): isi satu tur pengenalan sebagai JSON baca-saja, diminta klien hanya saat
    // tombol Bantuan ditekan. Langkah disaring per kapabilitas di server; id tak dikenal atau tur yang tidak
    // terlihat pengguna = 404 (bukan 403), supaya keberadaan tur tidak bocor. Tanpa kapabilitas `can:` di rute:
    // gerbangnya `TourGate`, per tur dan per langkah.
    Route::get('help/tours/{tour}', [TourController::class, 'show'])
        ->name('help.tours.show')
        ->where('tour', '[a-z0-9-]+')
        ->middleware('tenant');

    // SCR-B02 Tugas Saya (checkpoint 2.12) -- can:task.view menahan akses
    // langsung ke URL bagi Bendahara/Sekretariat/Romo dengan 403 (SCR-A06),
    // bukan cuma menyembunyikan menu/slot bottom nav (AC-09, N-01).
    Route::get('tasks', [TasksController::class, 'index'])->name('tasks.index')->middleware(['tenant', 'can:task.view']);

    // Halaman pintu masuk Master Data (checkpoint 3.1). Wewenangnya turunan
    // dari layar-layar master di bawahnya, jadi diperiksa di kontroler lewat
    // MasterDataCatalog, bukan satu kapabilitas `can:` di sini.
    Route::get('master-data', [MasterDataController::class, 'index'])->name('master-data.index')->middleware('tenant');

    // Layar master (checkpoint 3.2 dst.). Kapabilitas per rute mengikuti
    // MasterDataCatalog dan UI Blueprint §7: lihat dan kelola bisa berbeda.
    Route::prefix('master-data')->name('master-data.')->middleware('tenant')->group(function () {
        // SCR-L06 Satuan Hitung -- Admin saja.
        Route::middleware('can:master.other.manage')->group(function () {
            Route::get('units', [UnitController::class, 'index'])->name('units.index');
            Route::post('units', [UnitController::class, 'store'])->name('units.store');
            Route::put('units/{unit}', [UnitController::class, 'update'])->name('units.update');
            Route::delete('units', [UnitController::class, 'destroy'])->name('units.destroy');
        });

        // SCR-L07 Status Aset -- lihat: master.status.view, kelola: Admin.
        Route::get('statuses', [StatusController::class, 'index'])->name('statuses.index')->middleware('can:master.status.view');
        Route::middleware('can:master.other.manage')->group(function () {
            Route::post('statuses', [StatusController::class, 'store'])->name('statuses.store');
            Route::put('statuses/{status}', [StatusController::class, 'update'])->name('statuses.update');
            Route::delete('statuses', [StatusController::class, 'destroy'])->name('statuses.destroy');
        });

        // SCR-L01-L03 Kategori Induk & Sub-kategori (3.3a) -- lihat:
        // master.category.view, kelola: Admin.
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index')->middleware('can:master.category.view');
        Route::middleware('can:master.other.manage')->group(function () {
            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::post('categories/{category}/subcategories', [CategoryController::class, 'storeSubcategory'])->name('categories.subcategories.store');
            Route::put('subcategories/{subcategory}', [CategoryController::class, 'updateSubcategory'])->name('subcategories.update');
            Route::delete('categories', [CategoryController::class, 'destroy'])->name('categories.destroy');

            // SCR-L05 Custom Field per Kategori (3.3b) -- Admin saja.
            Route::get('categories/{category}/custom-fields', [CustomFieldController::class, 'index'])->name('categories.custom-fields.index');
            Route::post('categories/{category}/custom-fields', [CustomFieldController::class, 'store'])->name('categories.custom-fields.store');
            Route::put('custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
            Route::delete('custom-fields', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');
        });

        // SCR-L04 Jenis Barang (3.3b) -- tambah dan ganti nama: Admin dan
        // Inventaris (master.item-type.create); nonaktif dan hapus: Admin.
        Route::middleware('can:master.item-type.create')->group(function () {
            Route::post('subcategories/{subcategory}/items', [ItemController::class, 'store'])->name('subcategories.items.store');
            Route::put('items/{item}', [ItemController::class, 'update'])->name('items.update');
        });
        Route::delete('items', [ItemController::class, 'destroy'])->name('items.destroy')->middleware('can:master.other.manage');

        // SCR-L12 Referensi Kelompok Pajak (3.3a) -- lihat:
        // master.reference.view, penanda review: Admin.
        Route::get('tax-groups', [TaxGroupController::class, 'index'])->name('tax-groups.index')->middleware('can:master.reference.view');
        Route::put('tax-groups/reviews/{category}', [TaxGroupController::class, 'review'])->name('tax-groups.review')->middleware('can:master.other.manage');

        // SCR-L13 Kata Kunci Barang Habis Pakai -- Admin saja.
        Route::middleware('can:master.other.manage')->group(function () {
            Route::get('consumable-keywords', [ConsumableKeywordController::class, 'index'])->name('consumable-keywords.index');
            Route::post('consumable-keywords', [ConsumableKeywordController::class, 'store'])->name('consumable-keywords.store');
            Route::put('consumable-keywords/{keyword}', [ConsumableKeywordController::class, 'update'])->name('consumable-keywords.update');
            Route::delete('consumable-keywords', [ConsumableKeywordController::class, 'destroy'])->name('consumable-keywords.destroy');
        });

        // SCR-L14 Divisi Pengelola dan SCR-L08 Alasan Pemindahan (3.4) --
        // Admin saja.
        Route::middleware('can:master.other.manage')->group(function () {
            Route::get('divisions', [DivisionController::class, 'index'])->name('divisions.index');
            Route::post('divisions', [DivisionController::class, 'store'])->name('divisions.store');
            Route::put('divisions/{division}', [DivisionController::class, 'update'])->name('divisions.update');
            Route::delete('divisions', [DivisionController::class, 'destroy'])->name('divisions.destroy');

            Route::get('transfer-reasons', [TransferReasonController::class, 'index'])->name('transfer-reasons.index');
            Route::post('transfer-reasons', [TransferReasonController::class, 'store'])->name('transfer-reasons.store');
            Route::put('transfer-reasons/{transferReason}', [TransferReasonController::class, 'update'])->name('transfer-reasons.update');
            Route::delete('transfer-reasons', [TransferReasonController::class, 'destroy'])->name('transfer-reasons.destroy');
        });

        // SCR-L11 Peminjam (3.4) -- lihat: master.borrower.view, kelola: Admin.
        Route::get('borrowers', [BorrowerController::class, 'index'])->name('borrowers.index')->middleware('can:master.borrower.view');
        Route::middleware('can:master.other.manage')->group(function () {
            Route::post('borrowers', [BorrowerController::class, 'store'])->name('borrowers.store');
            Route::put('borrowers/{borrower}', [BorrowerController::class, 'update'])->name('borrowers.update');
            Route::delete('borrowers', [BorrowerController::class, 'destroy'])->name('borrowers.destroy');
        });

        // SCR-L09 Mitra (3.5, BR-152) -- lihat: master.reference.view, kelola:
        // Admin tenant SY saja lewat PartnerPolicy (bukan cuma can:
        // master.partner.manage -- lihat docblock PartnerController).
        Route::get('partners', [PartnerController::class, 'index'])->name('partners.index')->middleware('can:master.reference.view');
        Route::middleware('can:manage,'.Partner::class)->group(function () {
            Route::post('partners', [PartnerController::class, 'store'])->name('partners.store');
            Route::put('partners/{partner}', [PartnerController::class, 'update'])->name('partners.update');
            Route::delete('partners', [PartnerController::class, 'destroy'])->name('partners.destroy');
        });

        // SCR-L10 Donatur (3.5, BR-151) -- lihat: master.reference.view,
        // kelola: master.donor.manage (tanpa batasan tenant).
        Route::get('donors', [DonorController::class, 'index'])->name('donors.index')->middleware('can:master.reference.view');
        Route::middleware('can:master.donor.manage')->group(function () {
            Route::post('donors', [DonorController::class, 'store'])->name('donors.store');
            Route::put('donors/{donor}', [DonorController::class, 'update'])->name('donors.update');
            Route::delete('donors', [DonorController::class, 'destroy'])->name('donors.destroy');
        });

        // SCR-L15 Lokasi Utama (3.6, FR-03, BR-162) -- Admin saja, sama pola
        // dengan Divisi/Alasan Pemindahan (can:master.other.manage).
        Route::middleware('can:master.other.manage')->group(function () {
            Route::get('main-locations', [MainLocationController::class, 'index'])->name('main-locations.index');
            Route::post('main-locations', [MainLocationController::class, 'store'])->name('main-locations.store');
            Route::put('main-locations/{main_location}', [MainLocationController::class, 'update'])->name('main-locations.update');
            Route::delete('main-locations', [MainLocationController::class, 'destroy'])->name('main-locations.destroy');
        });

        // SCR-L16 Jenis Pekerjaan (6.2b, BR-06) -- Admin saja, pola yang sama.
        Route::middleware('can:master.other.manage')->group(function () {
            Route::get('work-types', [WorkTypeController::class, 'index'])->name('work-types.index');
            Route::post('work-types', [WorkTypeController::class, 'store'])->name('work-types.store');
            Route::put('work-types/{workType}', [WorkTypeController::class, 'update'])->name('work-types.update');
            Route::delete('work-types', [WorkTypeController::class, 'destroy'])->name('work-types.destroy');
        });
    });

    // Grup C Aset -- checkpoint 4.2a: SCR-C04 wizard Catat Aset, SCR-C02
    // Daftar Draft, SCR-C09 Finalisasi. Wizard: asset.manage; draft juga
    // asset.bulk-draft ("Input massal / draft aset", PRD-10). SCR-C01 Daftar
    // Aset (assets.index) ada di grup `asset.view` di bawahnya (4.4a).
    Route::prefix('assets')->name('assets.')->middleware(['tenant', 'can:asset.manage'])->group(function () {
        Route::middleware('can:asset.bulk-draft')->group(function () {
            Route::get('create', [AssetDraftController::class, 'create'])->name('create');
            // SCR-C05 Input Massal (checkpoint 4.3a): wizard sama, ditambah jumlah unit.
            Route::get('bulk', [AssetDraftController::class, 'createBulk'])->name('bulk.create');

            Route::prefix('drafts')->name('drafts.')->group(function () {
                Route::get('/', [AssetDraftController::class, 'index'])->name('index');
                Route::post('/', [AssetDraftController::class, 'store'])->name('store');
                Route::get('{draft}/edit', [AssetDraftController::class, 'edit'])->name('edit');
                // POST, bukan PUT: form berisi unggahan foto (multipart).
                Route::post('{draft}', [AssetDraftController::class, 'update'])->name('update');
                Route::delete('{draft}', [AssetDraftController::class, 'destroy'])->name('destroy');
                Route::get('{draft}/finalize', [AssetFinalizationController::class, 'show'])->name('finalize.show');
                Route::post('{draft}/finalize', [AssetFinalizationController::class, 'store'])->name('finalize.store');
            });

            // SCR-C07 Unggah Invoice & Hasil Baca, SCR-C08 Pemilahan Item
            // (checkpoint 4.2b, ADR-0011). Unggah dibatasi per petugas
            // (`invoice-read`) supaya kuota Gemini tier gratis tidak habis.
            Route::prefix('invoice')->name('invoice.')->group(function () {
                Route::get('/', [AssetInvoiceController::class, 'create'])->name('create');
                Route::post('upload', [AssetInvoiceController::class, 'upload'])->name('upload')->middleware('throttle:invoice-read');
                Route::post('read', [AssetInvoiceController::class, 'read'])->name('read')->middleware('throttle:invoice-read');
                Route::get('files/{file}', [AssetInvoiceController::class, 'file'])->name('file');
                Route::post('drafts', [AssetInvoiceController::class, 'drafts'])->name('drafts.store');
            });
        });

        // SCR-C06 Impor Excel (checkpoint 4.3b, BR-124--126, G-16, G-18).
        // Admin saja -- kapabilitas terpisah dari `asset.bulk-draft`. Baris
        // lolos langsung jadi aset final, tidak lewat `asset_drafts`.
        Route::prefix('import')->name('import.')->middleware('can:asset.import-excel')->group(function () {
            Route::get('/', [AssetImportController::class, 'index'])->name('index');
            Route::get('template', [AssetImportController::class, 'template'])->name('template');
            Route::post('upload', [AssetImportController::class, 'upload'])->name('upload');
            Route::post('{session}/validate', [AssetImportController::class, 'validateImport'])->name('validate');
            Route::get('{session}/failures', [AssetImportController::class, 'failures'])->name('failures');
            Route::post('{session}/confirm', [AssetImportController::class, 'confirm'])->name('confirm');
            Route::delete('{session}', [AssetImportController::class, 'destroy'])->name('destroy');
        });

        // SCR-C10 Cetak Stiker QR (checkpoint 4.2c, FR-06). Dibuka dengan
        // `?ids[]=` dari SCR-C09 sekarang, dari Daftar Aset (4.4) dan Input Massal
        // (4.3) nanti. `record` mencatat riwayat cetak (G-15).
        Route::get('stickers', [AssetStickerController::class, 'index'])->name('stickers.index');
        Route::post('stickers/prints', [AssetStickerController::class, 'record'])->name('stickers.record');

        Route::get('{asset}/finalized', [AssetFinalizationController::class, 'finalized'])->name('finalized');

        // Tombol Tambah Jenis Barang di wizard (H-34) -- aturan dan pemeriksaan
        // sama dengan SCR-L04, hanya kembali ke wizard.
        Route::post('wizard/subcategories/{subcategory}/items', [ItemController::class, 'storeFromWizard'])
            ->name('wizard-items.store')
            ->middleware('can:master.item-type.create');

        // Tombol Tambah Mitra di draft aset: hanya yang berhak mengelola Mitra
        // (BR-152, Admin tenant SY), sama dengan layar Mitra.
        Route::post('wizard/partners', [PartnerController::class, 'storeFromWizard'])
            ->name('wizard-partners.store')
            ->middleware('can:manage,'.Partner::class);
    });

    // SCR-C01 Daftar Aset dan SCR-C03 Detail Aset (checkpoint 4.4a) -- dilihat
    // ketujuh role (`asset.view`), jadi di luar grup `asset.manage` di atas.
    // `whereUuid` menjaga rute statis (create, bulk, drafts, import, stickers,
    // wizard) tetap milik grup di atas dan tidak tertelan `{asset}`. Ubah
    // status (SCR-C16) memakai AssetPolicy::changeStatus, yang memeriksa
    // kapabilitasnya sendiri lebih dulu (ADR-0003); riwayat status hanya
    // ditambah lewat rute ini, tanpa rute ubah/hapus (S-04).
    Route::prefix('assets')->name('assets.')->middleware(['tenant', 'can:asset.view'])->group(function () {
        Route::get('/', [AssetController::class, 'index'])->name('index');
        Route::get('{asset}', [AssetController::class, 'show'])->name('show')->whereUuid('asset');
        Route::post('{asset}/status', [AssetStatusController::class, 'store'])
            ->name('status.store')
            ->whereUuid('asset')
            ->middleware('can:changeStatus,asset');

        // SCR-F02 Pemindahan Aset Permanen (checkpoint 5.1a): AssetPolicy::move
        // memeriksa `asset.move` sendiri. Riwayat pemindahan hanya ditambah lewat
        // rute ini; tanpa rute ubah/hapus (BR-20, BR-143, S-04).
        Route::post('{asset}/transfers', [AssetTransferController::class, 'store'])
            ->name('transfers.store')
            ->whereUuid('asset')
            ->middleware('can:move,asset');

        // SCR-F09 Koreksi Pemindahan (checkpoint 5.2, BR-143, G-84): menambah baris
        // pembatalan, bukan mengubah baris lama (S-04). `scopeBindings()`: baris milik
        // aset lain di URL = 404; wewenang sama dengan memindah (`asset.move`).
        Route::post('{asset}/transfers/{transfer}/cancellation', [AssetTransferCancellationController::class, 'store'])
            ->name('transfers.cancellation.store')
            ->whereUuid(['asset', 'transfer'])
            ->scopeBindings()
            ->middleware('can:move,asset');

        // SCR-F04 Peminjaman dan SCR-F05/F06 Pengembalian (checkpoint 5.4a): satu
        // kapabilitas `asset.loan.record`, diperiksa AssetPolicy::recordLoan sendiri.
        // Baris peminjaman hanya ditambah dan kolom pengembaliannya diisi sekali;
        // tanpa rute ubah/hapus (BR-20, S-04). `scopeBindings()`: peminjaman milik
        // aset lain/tenant lain di URL = 404. Daftar aktif ada di `loans.index` (5.4b, di luar prefix ini).
        Route::post('{asset}/loans', [AssetLoanController::class, 'store'])
            ->name('loans.store')
            ->whereUuid('asset')
            ->middleware('can:recordLoan,asset');
        Route::post('{asset}/loans/{loan}/return', [AssetLoanReturnController::class, 'store'])
            ->name('loans.return.store')
            ->whereUuid(['asset', 'loan'])
            ->scopeBindings()
            ->middleware('can:recordLoan,asset');

        // SCR-F08 Hibah Antar Tenant (checkpoint 5.6a): halaman pengajuan dan penyimpanannya, wewenang
        // `AssetPolicy::grant` (`asset.grant.inter-tenant`). Menambah baris Buku jenis Hibah; aset asal tidak
        // disentuh sampai BA final diunggah. Tanpa rute ubah/hapus (BR-20, S-04).
        Route::get('{asset}/grants/create', [AssetGrantController::class, 'create'])
            ->name('grants.create')
            ->whereUuid('asset')
            ->middleware('can:grant,asset');
        Route::post('{asset}/grants', [AssetGrantController::class, 'store'])
            ->name('grants.store')
            ->whereUuid('asset')
            ->middleware('can:grant,asset');

        // SCR-C11 Edit Aset (checkpoint 4.4b): AssetPolicy::update memeriksa
        // `asset.manage` sendiri. POST, bukan PUT: form berisi unggahan foto
        // (multipart), sama dengan draft. Tidak ada rute hapus aset.
        Route::get('{asset}/edit', [AssetEditController::class, 'edit'])
            ->name('edit')
            ->whereUuid('asset')
            ->middleware('can:update,asset');
        Route::post('{asset}', [AssetEditController::class, 'update'])
            ->name('update')
            ->whereUuid('asset')
            ->middleware('can:update,asset');

        // Jadwal Pemeliharaan (FR-12 Jalur A, 6.2a): satu rute simpan (buat-atau-ubah), tanpa hapus.
        // AssetPolicy::manageMaintenanceSchedule memeriksa `asset.manage` sendiri (ADR-0003).
        Route::put('{asset}/maintenance-schedule', [AssetMaintenanceScheduleController::class, 'update'])
            ->name('maintenance-schedule.update')
            ->whereUuid('asset')
            ->middleware('can:manageMaintenanceSchedule,asset');

        // Pemeliharaan Internal (FR-12 Jalur A, 6.3a): catat (POST multipart, AssetPolicy::recordMaintenance
        // memeriksa `maintenance.record-without-vendor` dan `maintenance.view` sendiri) dan penyajian foto
        // (cukup `asset.view` dari grup ini; disk privat, lewat controller). Tanpa rute ubah/hapus (BR-20,
        // S-04). `scopeBindings()`: catatan milik aset lain/tenant lain di URL = 404.
        Route::post('{asset}/maintenances', [AssetMaintenanceController::class, 'store'])
            ->name('maintenances.store')
            ->whereUuid('asset')
            ->middleware('can:recordMaintenance,asset');
        Route::get('{asset}/maintenances/{maintenance}/photo/{kind}', [AssetMaintenanceController::class, 'photo'])
            ->name('maintenances.photo')
            ->whereUuid(['asset', 'maintenance'])
            ->where('kind', 'before|after')
            ->scopeBindings();

        // Item Anak (FR-07): Tipe A (4.5a) tambah, ubah, tuntaskan; Tipe B (4.5b)
        // tambah, ubah, ubah status.
        // AssetPolicy::manageChildItems hanya memeriksa kapabilitas
        // `asset.child-item.manage` sendiri (ADR-0003). Penolakan aset berstatus
        // milik proses dilakukan ChildItemEditor/ChildItemSettler (422).
        // `scopeBindings` membuat item aset lain/tenant lain 404. Tidak ada
        // rute hapus Item Anak maupun ubah/hapus riwayat penuntasan (BR-65,
        // S-04); membaca lewat Detail Aset.
        Route::scopeBindings()->middleware('can:manageChildItems,asset')->group(function () {
            Route::post('{asset}/child-items', [AssetChildItemController::class, 'store'])
                ->name('child-items.store')
                ->whereUuid('asset');
            Route::patch('{asset}/child-items/{childItem}', [AssetChildItemController::class, 'update'])
                ->name('child-items.update')
                ->whereUuid(['asset', 'childItem']);
            Route::post('{asset}/child-items/{childItem}/status', [AssetChildItemStatusController::class, 'store'])
                ->name('child-items.status.store')
                ->whereUuid(['asset', 'childItem']);
            Route::get('{asset}/child-items/{childItem}/settlements/preview', [AssetChildItemSettlementController::class, 'preview'])
                ->name('child-items.settlements.preview')
                ->whereUuid(['asset', 'childItem']);
            Route::post('{asset}/child-items/{childItem}/settlements', [AssetChildItemSettlementController::class, 'store'])
                ->name('child-items.settlements.store')
                ->whereUuid(['asset', 'childItem']);
        });
    });

    // SCR-D01 Pemindai QR Aset (checkpoint 4.6, FR-06): kamera dan ketikan
    // manual masuk lewat POST /scan; nomor aset membuka kartu ringkas, URL
    // ruangan dialihkan ke qr.rooms.show. Dibatasi `asset.scan-qr`; kartu
    // memeriksa `asset.view` lewat AssetPolicy::view. Tanpa rute tulis.
    Route::prefix('scan')->name('scan.')->middleware(['tenant', 'can:asset.scan-qr'])->group(function () {
        Route::get('/', [ScanController::class, 'index'])->name('index');
        Route::post('/', [ScanController::class, 'resolve'])->name('resolve');
        Route::get('assets/{asset}', [ScanController::class, 'show'])->name('assets.show')->whereUuid('asset');
    });

    // SCR-F01 Riwayat Pemindahan (checkpoint 5.1b): layar baca, dibatasi
    // `movement.view`. Tanpa rute tulis, ubah, atau hapus (BR-20, S-04);
    // pemindahan ditambah lewat `assets.transfers.store`.
    Route::get('movements', [MovementController::class, 'index'])
        ->name('movements.index')
        ->middleware(['tenant', 'can:movement.view']);

    // SCR-F05 Daftar Peminjaman Aktif (checkpoint 5.4b): layar baca, dibatasi `movement.view`,
    // DI LUAR prefix assets. Nama `loans.index` dipatok DashboardController::DETAIL_ROUTES.
    // Tanpa rute tulis, ubah, atau hapus (BR-20, S-04).
    Route::get('loans', [LoanController::class, 'index'])
        ->name('loans.index')
        ->middleware(['tenant', 'can:movement.view']);

    // SCR-G01 Rekomendasi Pemeliharaan Rutin (checkpoint 6.4b, FR-12 Jalur A): layar baca, dibatasi
    // `maintenance.view`, DI LUAR prefix assets. Nama `maintenance.recommendations.index` dipatok
    // DashboardController::DETAIL_ROUTES (`maintenance_queue`). Tanpa rute tulis; pencatatan lewat dialog
    // di tab Riwayat Pemeliharaan Detail Aset (K-6).
    Route::get('maintenance/recommendations', [MaintenanceRecommendationController::class, 'index'])
        ->name('maintenance.recommendations.index')
        ->middleware(['tenant', 'can:maintenance.view']);

    // Purchase Order (checkpoint 6.5a, FR-13): rute tulis Draft; layar Daftar (SCR-G03) dan Detail (SCR-G06) sejak
    // 6.5b, pintu Terbit dan Batal di 6.6. Parameter `{purchaseOrder}` (BUKAN `grant`: `Route::bind('grant')`
    // berlaku global). PO tenant lain 404 (TenantScope + urutan middleware 3.3b). Rute statis `purchase-orders`
    // didaftarkan SEBELUM `{purchaseOrder}`.
    Route::get('purchase-orders', [PurchaseOrderScreenController::class, 'index'])
        ->name('purchase-orders.index')
        ->middleware(['tenant', 'can:viewAny,'.PurchaseOrder::class]);
    // SCR-G04 Buat PO (jenis di URL; `?ids[]=` dari Rekomendasi) dan SCR-G05 Ubah Draft (6.5b): hanya form; yang
    // menulis tetap rute POST/PUT di bawah. Rute statis `create/{type}` didaftarkan sebelum `{purchaseOrder}`.
    Route::get('purchase-orders/create/{type}', [PurchaseOrderScreenController::class, 'create'])
        ->name('purchase-orders.create')
        ->whereIn('type', ['rutin', 'insidental'])
        ->middleware(['tenant', 'can:create,'.PurchaseOrder::class]);
    // Pencarian aset lewat scan QR di form PO (6.5b, S1/S2): JSON baca-saja, butuh `po.create` + `maintenance.view`
    // (Policy `create`), `asset.scan-qr`, dan `asset.view`. Didaftarkan SEBELUM `{purchaseOrder}`.
    Route::get('purchase-orders/scan-candidate', [PurchaseOrderScanController::class, 'candidate'])
        ->name('purchase-orders.scan-candidate')
        ->middleware(['tenant', 'can:create,'.PurchaseOrder::class, 'can:asset.scan-qr', 'can:asset.view']);
    Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderScreenController::class, 'show'])
        ->name('purchase-orders.show')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:view,purchaseOrder']);
    Route::get('purchase-orders/{purchaseOrder}/edit', [PurchaseOrderScreenController::class, 'edit'])
        ->name('purchase-orders.edit')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:updateDraft,purchaseOrder']);
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])
        ->name('purchase-orders.store')
        ->middleware(['tenant', 'can:create,'.PurchaseOrder::class]);
    Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])
        ->name('purchase-orders.update')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:updateDraft,purchaseOrder']);
    // Terbit (unggah scan ber-TTD), Batal, dan unduh berkas (checkpoint 6.6a, FR-13, ST-P5). Wewenang lewat Policy;
    // aturan bisnis ditegakkan PurchaseOrderLifecycle.
    Route::post('purchase-orders/{purchaseOrder}/issue', [PurchaseOrderController::class, 'issue'])
        ->name('purchase-orders.issue.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:issue,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/cancellation', [PurchaseOrderController::class, 'cancel'])
        ->name('purchase-orders.cancellation.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:cancel,purchaseOrder']);
    // Selesai, Draft Konfirmasi, dan Tutup PO (checkpoint 6.11a, FR-14, Q-G1..Q-G3). Parameter tetap `{purchaseOrder}`.
    Route::post('purchase-orders/{purchaseOrder}/completion', [PurchaseOrderController::class, 'complete'])
        ->name('purchase-orders.completion.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:complete,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/confirmation', [PurchaseOrderController::class, 'issueConfirmation'])
        ->name('purchase-orders.confirmation.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:issueConfirmation,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/confirmation/scan', [PurchaseOrderController::class, 'closeWithConfirmation'])
        ->name('purchase-orders.confirmation.scan.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:uploadConfirmation,purchaseOrder']);
    Route::get('purchase-orders/{purchaseOrder}/confirmation/file', [PurchaseOrderDocumentController::class, 'confirmation'])
        ->name('purchase-orders.confirmation.file')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:viewDocuments,purchaseOrder']);
    Route::get('purchase-orders/{purchaseOrder}/offer/file', [PurchaseOrderDocumentController::class, 'offer'])
        ->name('purchase-orders.offer.file')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:viewDocuments,purchaseOrder']);
    Route::get('purchase-orders/{purchaseOrder}/signed/file', [PurchaseOrderDocumentController::class, 'signed'])
        ->name('purchase-orders.signed.file')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:viewDocuments,purchaseOrder']);
    // SCR-G07 Cetak PO (checkpoint 6.6b, Q1 = A, Q9): HTML + `window.print`, semua status bagi `maintenance.view`.
    // Parameter tetap `{purchaseOrder}` (BUKAN `grant`, G-278).
    Route::get('purchase-orders/{purchaseOrder}/print', [PurchaseOrderScreenController::class, 'print'])
        ->name('purchase-orders.print')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:print,purchaseOrder']);

    // SCR-G12 Cetak Draft Konfirmasi (checkpoint 6.11b): 404 bila Draft Konfirmasi belum terbit; wewenang = Policy `print` (`maintenance.view`, UI Blueprint SCR-G12: lihat bagi semua peran selain Auditor).
    Route::get('purchase-orders/{purchaseOrder}/confirmation/print', [PurchaseOrderScreenController::class, 'confirmationPrint'])
        ->name('purchase-orders.confirmation.print')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:print,purchaseOrder']);

    // Sesi Kerja Vendor (checkpoint 6.7a, ADR-0013): Buka, Tutup, Terbitkan Ulang Tautan. Jawaban JSON (SCR-G09 lahir di 6.7c).
    // Parameter `{purchaseOrder}` + `{workSession}` (BUKAN `grant`); dua rute bawah `scopeBindings()`: sesi milik PO lain 404.
    Route::post('purchase-orders/{purchaseOrder}/work-sessions', [WorkSessionController::class, 'store'])
        ->name('purchase-orders.work-sessions.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:openWorkSession,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/work-sessions/{workSession}/closure', [WorkSessionController::class, 'close'])
        ->name('purchase-orders.work-sessions.closure.store')
        ->whereUuid(['purchaseOrder', 'workSession'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:closeWorkSession,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/work-sessions/{workSession}/link', [WorkSessionController::class, 'reissue'])
        ->name('purchase-orders.work-sessions.link.store')
        ->whereUuid(['purchaseOrder', 'workSession'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:reissueWorkSessionLink,purchaseOrder']);

    // Setujui / Tolak usulan status vendor (checkpoint 6.9b-2, ADR-0013 butir 14-19). Parameter `{purchaseOrder}` + `{statusProposal}`
    // (BUKAN `grant`/`proposal`; `Route::bind('grant')` global); `scopeBindings()`: usulan milik PO lain 404. Binding mendahului `can`.
    Route::post('purchase-orders/{purchaseOrder}/status-proposals/{statusProposal}/approve', [StatusProposalController::class, 'approve'])
        ->name('purchase-orders.status-proposals.approve')
        ->whereUuid(['purchaseOrder', 'statusProposal'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:decideStatusProposal,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/status-proposals/{statusProposal}/reject', [StatusProposalController::class, 'reject'])
        ->name('purchase-orders.status-proposals.reject')
        ->whereUuid(['purchaseOrder', 'statusProposal'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:decideStatusProposal,purchaseOrder']);
    // Foto vendor untuk petugas (6.9b-2, C6): hanya foto baris kerja PO ini; `{photo}` string tanpa binding implisit; semua kegagalan 404.
    Route::get('purchase-orders/{purchaseOrder}/vendor-photos/{photo}', [StatusProposalPhotoController::class, 'show'])
        ->name('purchase-orders.vendor-photos.show')
        ->whereUuid(['purchaseOrder', 'photo'])
        ->middleware(['tenant', 'can:viewStatusProposals,purchaseOrder']);

    // Pembayaran PO (checkpoint 6.11c, FR-13, G-196): Catat, Batalkan (koreksi lewat baris baru), dan unduh invoice. Parameter
    // `{purchaseOrder}` + `{payment}` (BUKAN `grant`); `scopeBindings()`: pembayaran milik PO lain 404 (binding mendahului `can`).
    Route::post('purchase-orders/{purchaseOrder}/payments', [PurchaseOrderPaymentController::class, 'store'])
        ->name('purchase-orders.payments.store')
        ->whereUuid('purchaseOrder')
        ->middleware(['tenant', 'can:recordPayment,purchaseOrder']);
    Route::post('purchase-orders/{purchaseOrder}/payments/{payment}/void', [PurchaseOrderPaymentController::class, 'void'])
        ->name('purchase-orders.payments.void')
        ->whereUuid(['purchaseOrder', 'payment'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:recordPayment,purchaseOrder']);
    Route::get('purchase-orders/{purchaseOrder}/payments/{payment}/invoice', [PurchaseOrderDocumentController::class, 'paymentInvoice'])
        ->name('purchase-orders.payments.invoice')
        ->whereUuid(['purchaseOrder', 'payment'])
        ->scopeBindings()
        ->middleware(['tenant', 'can:viewPayments,purchaseOrder']);

    // Daftar Tindak Lanjut (SCR-G11, checkpoint 6.10b, BR-45, FR-15): baca-saja, Policy `viewAny` (nama dipatok
    // `TasksController::CATEGORY_ROUTES`). Daftar usulan menunggu lintas PO (IA 7.5): Policy `viewAny` usulan.
    Route::get('maintenance/follow-ups', [FollowUpController::class, 'index'])
        ->name('follow-ups.index')
        ->middleware(['tenant', 'can:viewAny,'.FollowUpItem::class]);
    Route::get('maintenance/status-proposals', [StatusProposalListController::class, 'index'])
        ->name('status-proposals.index')
        ->middleware(['tenant', 'can:viewAny,'.VendorStatusProposal::class]);

    // Tutup Tindak Lanjut (checkpoint 6.10a, BR-45, FR-15). Parameter `{followUpItem}` (BUKAN `grant`); tanpa `scopeBindings`; binding
    // mendahului `can` (baris tenant lain 404).
    Route::post('maintenance/follow-ups/{followUpItem}/close', [FollowUpController::class, 'close'])
        ->name('follow-ups.close')
        ->whereUuid('followUpItem')
        ->middleware(['tenant', 'can:close,followUpItem']);

    // SCR-F11 Buku Perpindahan Antar Tenant (checkpoint 5.5b, ADR-0012): layar baca, dibatasi
    // `movement.view`, DI LUAR prefix assets. Nama `transfer-ledger.index` dipatok
    // DashboardController::DETAIL_ROUTES. Tanpa rute tulis, ubah, atau hapus (BR-20, BR-175, S-04).
    Route::get('transfer-ledger', [TransferLedgerController::class, 'index'])
        ->name('transfer-ledger.index')
        ->middleware(['tenant', 'can:movement.view']);

    // SCR-F12 Cetak & Unggah BA Hibah (checkpoint 5.6a), SISI ASAL saja: `{grant}` terikat ke Buku Hibah
    // tenant asal (binding di atas), jadi tujuan dan tenant ketiga 404. Wewenang per aksi diperiksa
    // InterTenantTransferPolicy sendiri. Berkas BA hanya lewat `grants.document.file`. Tanpa rute
    // ubah atau hapus (BR-20, S-04); menerima hibah (sisi tujuan) = rute `incoming` di bawah (5.6b).
    Route::prefix('grants')->name('grants.')->middleware('tenant')->group(function () {
        // SCR-F13 Terima Hibah (checkpoint 5.6b), SISI TUJUAN: daftar hibah yang menunggu diterima, dan tombol
        // Terima yang membuka draft Input Tunggal terisi. Didaftarkan SEBELUM `{grant}`; `{incoming}` terikat ke Buku
        // sisi tujuan lewat `transfer_number` (binding di atas). Tanpa rute ubah atau hapus Buku (BR-20, S-04).
        Route::get('incoming', [IncomingGrantController::class, 'index'])
            ->name('incoming.index')->middleware('can:asset.manage');
        Route::post('incoming/{incoming}/receive', [IncomingGrantController::class, 'receive'])
            ->name('incoming.receive')->middleware('can:receiveGrant,incoming');

        Route::get('{grant}', [GrantController::class, 'show'])
            ->name('show')->whereUuid('grant')->middleware('can:viewGrantDocument,grant');
        Route::get('{grant}/print', [GrantController::class, 'print'])
            ->name('print')->whereUuid('grant')->middleware('can:viewGrantDocument,grant');
        Route::get('{grant}/document/file', [GrantController::class, 'file'])
            ->name('document.file')->whereUuid('grant')->middleware('can:viewGrantDocument,grant');
        Route::post('{grant}/document', [GrantController::class, 'uploadDocument'])
            ->name('document.store')->whereUuid('grant')->middleware('can:uploadGrantDocument,grant');
        Route::post('{grant}/cancellation', [GrantController::class, 'cancel'])
            ->name('cancellation.store')->whereUuid('grant')->middleware('can:cancelGrant,grant');
    });

    // SCR-F03 Pemindahan Massal (checkpoint 5.3, BR-136, BR-157): `asset.move` di rute, setara
    // AssetPolicy::move per aset. Segmen tetap `bulk`, tidak bentrok dengan `movements`.
    Route::get('movements/bulk', [BulkTransferController::class, 'create'])
        ->name('movements.bulk.create')
        ->middleware(['tenant', 'can:asset.move']);
    Route::post('movements/bulk', [BulkTransferController::class, 'store'])
        ->name('movements.bulk.store')
        ->middleware(['tenant', 'can:asset.move']);

    // Menu "Lokasi" (Grup E, checkpoint 3.6) -- di luar prefix master-data:
    // SCR-E01/E02/E04 dilihat seluruh role (can:location.view), menambah
    // Ruangan Admin saja (can:master.other.manage). SCR-E03/E05/E06/E07
    // (Detail Ruangan, Karakteristik, QR) checkpoint 3.7.
    Route::prefix('locations')->name('locations.')->middleware('tenant')->group(function () {
        Route::get('/', [LocationController::class, 'index'])->name('index')->middleware('can:location.view');

        Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index')->middleware('can:location.view');
        Route::get('rooms/{room}', [RoomController::class, 'show'])->name('rooms.show')->middleware('can:location.view');
        Route::middleware('can:master.other.manage')->group(function () {
            Route::post('rooms', [RoomController::class, 'store'])->name('rooms.store');
            Route::put('rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
        });
        Route::put('rooms/{room}/characteristics', [LocationCharacteristicController::class, 'update'])
            ->name('rooms.characteristics.update')
            ->middleware('can:master.room-characteristic.manage');
    });

    // Tautan tetap QR Ruangan (keputusan K-5): rute berbasis id Ruangan, tidak
    // pernah berubah supaya QR yang sudah dicetak tetap berlaku. Isinya SCR-D02
    // Halaman QR Ruangan sungguhan sejak checkpoint 5.7 (QrRoomController).
    Route::get('qr/ruangan/{room}', [QrRoomController::class, 'show'])
        ->name('qr.rooms.show')
        ->middleware(['tenant', 'can:location.view']);

    // SCR-M01-M05 Pengguna & Akses (checkpoint 3.8, FR-21) -- Admin saja
    // (can:user-role.manage). Layar-layar ini sendiri tidak menyasar tenant
    // tertentu (akun tidak bertenant), jadi tanpa prefix('master-data'); yang
    // menyasar tenant sasaran (beri/ganti/cabut role, nonaktifkan) diperiksa
    // ulang di kontroler lewat AdminReach/UserAccessPolicy (PRD-10 §
    // Jangkauan Admin -- diperiksa terhadap tenant sasaran, bukan aktif).
    Route::prefix('users')->name('users.')->middleware(['tenant', 'can:user-role.manage'])->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}', [UserController::class, 'show'])->name('show');
        Route::get('{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('{user}', [UserController::class, 'update'])->name('update');
        Route::put('{user}/deactivate', [UserController::class, 'deactivate'])->name('deactivate');
        Route::put('{user}/reactivate', [UserController::class, 'reactivate'])->name('reactivate');

        Route::get('{user}/roles/create', [UserRoleController::class, 'create'])->name('roles.create');
        Route::post('{user}/roles', [UserRoleController::class, 'store'])->name('roles.store');
        Route::put('{user}/roles/{tenant}', [UserRoleController::class, 'update'])->name('roles.update');
        Route::delete('{user}/roles/{tenant}', [UserRoleController::class, 'destroy'])->name('roles.destroy');
    });
});

require __DIR__.'/settings.php';
