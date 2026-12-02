<?php

namespace Tests\Support;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Enums\VendorWorkPhotoKind;
use App\Http\Controllers\Assets\AssetImportController;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetDraft;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Models\Borrower;
use App\Models\FollowUpItem;
use App\Models\InterTenantTransfer;
use App\Models\MasterCategory;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Rules\InternalBorrowerTenant;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Assets\ChildItems\ChildItemStatusChanger;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Portal\PortalTokenExchange;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\PoNumberIssuer;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantGrantReceiver;
use App\Support\Transfers\InterTenantTransferLedger;
use App\Support\Users\InitialAccountProvisioner;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\Concerns\InteractsWithContainer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Pekerjaan yang dijalankan proses anak test konkurensi (checkpoint 4.7b).
 * Setiap aksi memanggil SERVICE nyata, persis seperti pemanggilnya di
 * controller: model dimuat dulu (bisa basi), baru service mengunci barisnya
 * (G-61). Hasil dikembalikan sebagai array JSON-aman.
 */
final class ConcurrencyActions
{
    /** Penanda awal baris hasil di stdout proses anak. */
    public const RESULT_MARKER = '@@CONCURRENCY-RESULT@@';

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function run(string $action, array $params): array
    {
        $tenantId = (string) ($params['tenant_id'] ?? '');

        if ($tenantId !== '') {
            app(TenantContext::class)->set($tenantId, remember: false);
        }

        return match ($action) {
            'issue_number' => self::issueNumber($params),
            'finalize_draft' => self::finalizeDraft($params),
            'change_status' => self::changeStatus($params),
            'edit_status' => self::editStatus($params),
            'settle' => self::settle($params),
            'child_status' => self::childStatus($params),
            'import_confirm' => self::importConfirm($params),
            'move' => self::move($params),
            'move_many' => self::moveMany($params),
            'cancel_transfer' => self::cancelTransfer($params),
            'insert_cancellation_raw' => self::insertCancellationRaw($params),
            'record_loan' => self::recordLoan($params),
            'save_maintenance_schedule' => self::saveMaintenanceSchedule($params),
            'record_maintenance' => self::recordMaintenance($params),
            'issue_po_number' => self::issuePoNumber($params),
            'issue_po_number_then_fail' => self::issuePoNumberThenFail($params),
            'po_create_draft' => self::poCreateDraft($params),
            'po_update_draft' => self::poUpdateDraft($params),
            'po_transition' => self::poTransition($params),
            'po_issue' => self::poIssue($params),
            'po_cancel' => self::poCancel($params),
            'po_complete' => self::poComplete($params),
            'po_complete_after_submission' => self::poCompleteAfterSubmission($params),
            'po_issue_confirmation' => self::poIssueConfirmation($params),
            'po_close' => self::poClose($params),
            'po_close_upload' => self::poCloseUpload($params),
            'po_payment_record' => self::poPaymentRecord($params),
            'po_payment_void' => self::poPaymentVoid($params),
            'work_session_open' => self::workSessionOpen($params),
            'work_session_close' => self::workSessionClose($params),
            'work_session_reissue' => self::workSessionReissue($params),
            'portal_sign_in' => self::portalSignIn($params),
            'portal_submit_http' => self::portalSubmitHttp($params),
            'portal_page_http' => self::portalPageHttp($params),
            'po_detail_http' => self::poDetailHttp($params),
            'vendor_work_start' => self::vendorWorkStart($params),
            'vendor_work_photo' => self::vendorWorkPhoto($params),
            'vendor_work_finish' => self::vendorWorkFinish($params),
            'vendor_work_submit' => self::vendorWorkSubmit($params),
            'vendor_propose' => self::vendorPropose($params),
            'vendor_proposal_decide' => self::vendorProposalDecide($params),
            'follow_up_close' => self::followUpClose($params),
            'bootstrap_admin' => self::bootstrapAdmin($params),
            'return_loan' => self::returnLoan($params),
            'update_borrower' => self::updateBorrower($params),
            'insert_open_loan_raw' => self::insertOpenLoanRaw($params),
            'backfill_loan' => self::backfillLoan($params),
            'record_open_without_prepare' => self::recordOpenWithoutPrepare($params),
            'insert_ledger_raw' => self::insertLedgerRaw($params),
            'grant_request' => self::grantRequest($params),
            'grant_close' => self::grantClose($params),
            'grant_cancel' => self::grantCancel($params),
            'insert_grant_raw' => self::insertGrantRaw($params),
            'grant_open_draft' => self::grantOpenDraft($params),
            'grant_discard_draft' => self::grantDiscardDraft($params),
            'raw_set_to_asset' => self::rawSetToAsset($params),
            'raw_insert_receipt_step' => self::rawInsertReceiptStep($params),
            default => throw new InvalidArgumentException("Aksi konkurensi [{$action}] tidak dikenal."),
        };
    }

    /**
     * @return array{class: string, message: string, reason: string|null, errors: array<string, mixed>|null, status: int|null, sql_state: string|null}
     */
    public static function describe(Throwable $e): array
    {
        return [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'reason' => property_exists($e, 'reason') && is_string($e->reason) ? $e->reason : null,
            'errors' => $e instanceof ValidationException ? $e->errors() : null,
            'status' => $e instanceof HttpExceptionInterface ? $e->getStatusCode() : null,
            'sql_state' => $e instanceof QueryException ? (string) $e->getCode() : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function issueNumber(array $params): array
    {
        $category = MasterCategory::query()->findOrFail($params['category_id']);

        return ['asset_number' => app(AssetNumberIssuer::class)->issue($category, isset($params['year']) ? (int) $params['year'] : null)];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function finalizeDraft(array $params): array
    {
        // Seperti AssetFinalizationController: draft dimuat (route binding), lalu difinalkan.
        $draft = AssetDraft::query()->findOrFail($params['draft_id']);
        $assets = app(AssetFinalizer::class)->finalizeMany($draft, (string) $params['user_id']);

        return [
            'asset_ids' => array_map(fn (Asset $asset): string => $asset->id, $assets),
            'asset_numbers' => array_map(fn (Asset $asset): string => $asset->asset_number, $assets),
        ];
    }

    /**
     * Seperti StatusController::update(): Admin mengubah baris master status (mis. penanda
     * `mengunci_transaksi`) lewat model, tanpa mengunci tabel lain. Dibungkus
     * {@see ConcurrencyFailure::attempt()} -- jalur yang sama dengan controller (G-134 butir 9):
     * kegagalan proses dikembalikan sebagai `process_failure`, galat lain dilempar apa adanya.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function editStatus(array $params): array
    {
        $status = MasterStatus::query()->findOrFail($params['status_id']);
        $saved = ConcurrencyFailure::attempt('status.update', ['status_id' => $status->id], fn () => $status->update((array) $params['attributes']));

        return ['status_id' => $status->id, 'process_failure' => ! $saved];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function changeStatus(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $target = MasterStatus::query()->findOrFail($params['target_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $history = app(AssetStatusChanger::class)->changeManually($asset, $target, $by, (string) ($params['note'] ?? 'uji konkurensi'));

        return ['history_id' => $history->id, 'from' => $history->from_status_id, 'to' => $history->to_status_id];
    }

    /**
     * Seperti AssetTransferController: aset dimuat dulu (route binding, bisa
     * basi), baru AssetMover mengunci barisnya dan membandingkan lokasi.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function move(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $transfer = app(AssetMover::class)->move(
            $asset,
            (string) $params['to_location_id'],
            (string) $params['reason_id'],
            (string) $params['expected_location_id'],
            $by,
            (bool) ($params['confirmed'] ?? false),
        );

        return ['transfer_id' => $transfer->id, 'from' => $transfer->from_location_id, 'to' => $transfer->to_location_id];
    }

    /**
     * Seperti BulkTransferController: `AssetMover::moveMany()` memuat asetnya sendiri (pembacaan
     * awal tanpa kunci), lalu mengunci terurut. `lock_wait_timeout` (detik) menurunkan batas tunggu
     * kunci sesi ini (M20). Kegagalan proses (deadlock / batas tunggu kunci) dikembalikan sebagai
     * `process_failure`, persis cabang yang ditangkap controller; galat lain dilempar apa adanya.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function moveMany(array $params): array
    {
        $by = User::query()->findOrFail($params['user_id']);

        if (isset($params['lock_wait_timeout'])) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $params['lock_wait_timeout']);
        }

        try {
            $result = app(AssetMover::class)->moveMany((array) $params['items'], $by, (bool) ($params['confirmed'] ?? false));
        } catch (DeadlockException|QueryException $e) {
            if (! ConcurrencyFailure::detects($e)) {
                throw $e;
            }

            return ['process_failure' => true, 'exception' => $e::class, 'message' => $e->getMessage()];
        }

        return [
            'process_failure' => false,
            'batch_id' => $result->batchId,
            'moved' => array_map(fn (AssetTransfer $transfer): string => $transfer->asset_id, $result->moved),
            'rejected' => $result->rejected,
        ];
    }

    /**
     * Seperti AssetTransferCancellationController: aset dan baris dimuat dulu
     * (route binding, bisa basi), baru AssetMover mengunci aset dan menilai ulang.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function cancelTransfer(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $transfer = $asset->transfers()->whereKey($params['transfer_id'])->firstOrFail();
        $by = User::query()->findOrFail($params['user_id']);

        $cancellation = app(AssetMover::class)->cancelTransfer(
            $transfer,
            (string) $params['reason_id'],
            $by,
            (bool) ($params['confirmed'] ?? false),
        );

        return ['cancellation_id' => $cancellation->id, 'from' => $cancellation->from_location_id, 'to' => $cancellation->to_location_id];
    }

    /**
     * INSERT baris pembatalan langsung lewat DB::table, MELANGKAHI kunci aset dan seluruh
     * aturan: dipakai untuk membuktikan UNIQUE `cancels_transfer_id` sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function insertCancellationRaw(array $params): array
    {
        $id = (string) Str::uuid7();

        DB::table('asset_transfers')->insert(self::rawCancellationRow($id, $params));

        return ['cancellation_id' => $id];
    }

    /**
     * Baris pembatalan mentah untuk uji UNIQUE (dipakai juga oleh penahan di test).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function rawCancellationRow(string $id, array $params): array
    {
        $origin = AssetTransfer::query()->withoutGlobalScopes()->findOrFail($params['transfer_id']);

        return [
            'id' => $id,
            'tenant_id' => $origin->tenant_id,
            'asset_id' => $origin->asset_id,
            'from_location_id' => $origin->to_location_id,
            'to_location_id' => $origin->from_location_id,
            'master_transfer_reason_id' => $origin->master_transfer_reason_id,
            'kind' => $origin->kind->value,
            'during_audit_period' => 0,
            'is_cancellation' => 1,
            'cancels_transfer_id' => $origin->id,
            'created_by' => $origin->created_by,
            'created_at' => now(),
        ];
    }

    /**
     * Seperti AssetLoanController: aset dimuat dulu (route binding, bisa basi), baru
     * AssetLoanRecorder mengunci barisnya dan menilai ulang (checkpoint 5.4a).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function recordLoan(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $loan = app(AssetLoanRecorder::class)->record(
            $asset,
            (string) $params['borrower_id'],
            (string) $params['loan_date'],
            (string) $params['planned_return_date'],
            isset($params['note']) ? (string) $params['note'] : null,
            $by,
        );

        return ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id];
    }

    /**
     * Seperti `AssetMaintenanceScheduleController::update()` (checkpoint 6.2a, M63): aset dimuat dulu
     * (route binding), lalu `MaintenanceScheduleEditor::save()` mengunci aset dan jadwalnya.
     * Parameter: `asset_id`, `user_id`, `data` (isi `validated()`).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function saveMaintenanceSchedule(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $schedule = app(MaintenanceScheduleEditor::class)->save($asset, $params['data'], $by);

        return ['schedule_id' => $schedule->id, 'asset_id' => $schedule->asset_id];
    }

    /**
     * Seperti `AssetMaintenanceController::store()` (checkpoint 6.3a): aset dimuat dulu (route binding, bisa
     * basi), lalu `MaintenanceRecorder::record()` mengunci aset. Tanpa foto. Parameter: `asset_id`, `user_id`,
     * `data` (isi `validated()`).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function recordMaintenance(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $record = app(MaintenanceRecorder::class)->record($asset, $params['data'], null, null, $by);

        return ['record_id' => $record->id, 'asset_id' => $record->asset_id];
    }

    /**
     * Seperti pembuat Draft PO (checkpoint 6.5a, M79): `prepare()` di luar transaksi (baris penghitung sudah
     * disiapkan induk), lalu `issue()` di dalam transaksi. Parameter: `po_type`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function issuePoNumber(array $params): array
    {
        $type = PurchaseOrderType::from((string) $params['po_type']);
        $issuer = app(PoNumberIssuer::class);

        $year = PoNumberIssuer::yearNow();

        $issuer->prepare($type, $year);
        $issued = DB::transaction(fn () => $issuer->issue($type, $year));

        return ['po_number' => $issued->poNumber, 'sequence' => $issued->sequence];
    }

    /**
     * Seperti Draft yang gagal SESUDAH nomor terbit (M79b): `issue()` di dalam transaksi, lalu pengecualian
     * sebelum commit. Penghitung harus kembali ke nilai semula. Parameter: `po_type`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function issuePoNumberThenFail(array $params): array
    {
        $type = PurchaseOrderType::from((string) $params['po_type']);
        $issuer = app(PoNumberIssuer::class);
        $year = PoNumberIssuer::yearNow();

        $issuer->prepare($type, $year);
        DB::transaction(function () use ($issuer, $type, $year): void {
            $issuer->issue($type, $year);

            throw new RuntimeException('Draft gagal sesudah nomor terbit.');
        });

        return [];
    }

    /**
     * Seperti `PurchaseOrderController::store()` (checkpoint 6.5a): `PurchaseOrderWriter::create()`. Parameter: `user_id`,
     * `mitra_id`, `items` (daftar `asset_id`, `unit_price`, `quantity`), `po_type` (bawaan rutin), `subject` (bawaan
     * "Perihal uji PO"), `planned_start_date`, `planned_end_date` (bawaan null; 6.6c).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poCreateDraft(array $params): array
    {
        $by = User::query()->findOrFail($params['user_id']);
        $order = app(PurchaseOrderWriter::class)->create([
            'po_type' => (string) ($params['po_type'] ?? 'rutin'),
            'mitra_id' => (string) $params['mitra_id'],
            'subject' => $params['subject'] ?? 'Perihal uji PO',
            'planned_start_date' => $params['planned_start_date'] ?? null,
            'planned_end_date' => $params['planned_end_date'] ?? null,
            'items' => (array) $params['items'],
        ], null, $by);

        return ['po_id' => $order->id, 'po_number' => $order->po_number];
    }

    /**
     * Seperti `PurchaseOrderController::update()`: PO dimuat dulu (route binding, bisa basi), lalu
     * `PurchaseOrderWriter::updateDraft()`. Parameter: `po_id`, `user_id`, `mitra_id`, `items`, `expected_revision`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poUpdateDraft(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $updated = app(PurchaseOrderWriter::class)->updateDraft($order, [
            'mitra_id' => (string) $params['mitra_id'],
            'subject' => $params['subject'] ?? 'Perihal uji PO',
            'planned_start_date' => $params['planned_start_date'] ?? null,
            'planned_end_date' => $params['planned_end_date'] ?? null,
            'items' => (array) $params['items'],
        ], null, (int) $params['expected_revision'], $by);

        return ['po_id' => $updated->id, 'revision' => $updated->revision];
    }

    /**
     * Transisi lewat inti Lifecycle (subkelas probe; pintu publik baru lahir di 6.6): PO dimuat dulu, lalu id aset dibaca
     * tanpa kunci di luar transaksi, lalu transaksi. Parameter: `po_id`, `to`, `user_id`, `expected_revision`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poTransition(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $moved = app(PurchaseOrderLifecycleProbe::class)->move($order, PurchaseOrderStatus::from((string) $params['to']), $by, (int) $params['expected_revision']);

        return ['po_id' => $moved->id, 'status' => $moved->status->value, 'revision' => $moved->revision];
    }

    /**
     * Seperti `PurchaseOrderController::issue()` (checkpoint 6.6a): PO dimuat dulu (route binding, bisa basi), lalu pintu
     * `PurchaseOrderLifecycle::issue()` dengan jalur berkas ber-TTD yang SUDAH disimpan test di disk sungguhan. Pintu
     * dipanggil TANPA transaksi luar (syarat G-235). Parameter: `po_id`, `user_id`, `path`, `expected_revision`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poIssue(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $issued = app(PurchaseOrderLifecycle::class)->issue($order, (string) $params['path'], (int) $params['expected_revision'], $by);

        return ['po_id' => $issued->id, 'status' => $issued->status->value, 'revision' => $issued->revision];
    }

    /**
     * Seperti `PurchaseOrderController::cancel()`: pintu `PurchaseOrderLifecycle::cancel()`. Parameter: `po_id`, `user_id`,
     * `reason`, `expected_revision`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poCancel(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $by = User::query()->findOrFail($params['user_id']);

        if (isset($params['lock_wait_timeout'])) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $params['lock_wait_timeout']);
        }

        $cancelled = app(PurchaseOrderLifecycle::class)->cancel($order, (string) $params['reason'], (int) $params['expected_revision'], $by);

        return ['po_id' => $cancelled->id, 'status' => $cancelled->status->value, 'revision' => $cancelled->revision];
    }

    /**
     * Seperti `PurchaseOrderController::complete()` (6.11a): `PurchaseOrderLifecycle::complete()`. Parameter: `po_id`, `user_id`, `expected_revision`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poComplete(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $done = app(PurchaseOrderLifecycle::class)->complete($order, (int) $params['expected_revision'], User::query()->findOrFail($params['user_id']));

        return ['po_id' => $done->id, 'status' => $done->status->value, 'revision' => $done->revision];
    }

    /**
     * Seperti `PurchaseOrderCompletion` (6.11a): `completeAfterSubmission()`. Parameter: `po_id`, `session_id`. Hasil `completed` = true/false.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poCompleteAfterSubmission(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);

        return ['po_id' => $order->id, 'completed' => app(PurchaseOrderLifecycle::class)->completeAfterSubmission($order, (string) $params['session_id'])];
    }

    /**
     * Seperti `PurchaseOrderController::issueConfirmation()` (6.11a). Parameter: `po_id`, `user_id`, `expected_revision`, `me_name`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poIssueConfirmation(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $done = app(PurchaseOrderLifecycle::class)->issueConfirmation($order, (int) $params['expected_revision'], User::query()->findOrFail($params['user_id']), (string) $params['me_name']);

        return ['po_id' => $done->id, 'status' => $done->status->value, 'revision' => $done->revision];
    }

    /**
     * Seperti `PurchaseOrderController::closeWithConfirmation()` (6.11a) memakai jalur berkas yang SUDAH tersimpan (disk sungguhan,
     * disiapkan induk): `PurchaseOrderLifecycle::close()`. Parameter: `po_id`, `user_id`, `path`, `expected_revision`, dan
     * (6.11e) `expected_schedules` bila kotak jadwal dicentang.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poClose(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $done = app(PurchaseOrderLifecycle::class)->close($order, (string) $params['path'], (int) $params['expected_revision'], User::query()->findOrFail($params['user_id']), $params['expected_schedules'] ?? null);

        return ['po_id' => $done->id, 'status' => $done->status->value, 'revision' => $done->revision];
    }

    /**
     * Seperti `closeWithConfirmation()` sampai penyimpanan berkasnya (6.11e, M163): `closeWithUpload()` dengan berkas palsu ke disk
     * SUNGGUHAN. Parameter: `po_id`, `user_id`, `expected_revision`, `expected_schedules`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poCloseUpload(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $done = app(PurchaseOrderLifecycle::class)->closeWithUpload($order, UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf'), (int) $params['expected_revision'], User::query()->findOrFail($params['user_id']), $params['expected_schedules'] ?? null);

        return ['po_id' => $done->id, 'status' => $done->status->value, 'revision' => $done->revision];
    }

    /**
     * Seperti `PurchaseOrderPaymentController::store()` (6.11c): PO dimuat dulu (route binding, bisa basi), lalu
     * `PurchaseOrderPaymentRecorder::record()` TANPA transaksi luar. Parameter: `po_id`, `user_id`, `amount`, `paid_on`, `expected_entry_count`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poPaymentRecord(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $payment = app(PurchaseOrderPaymentRecorder::class)->record(
            $order,
            ['amount' => $params['amount'], 'paid_on' => $params['paid_on'], 'note' => null],
            null,
            (int) $params['expected_entry_count'],
            User::query()->findOrFail($params['user_id']),
        );

        return ['payment_id' => $payment->id, 'amount' => $payment->amount];
    }

    /**
     * Seperti `PurchaseOrderPaymentController::void()` (6.11c). Parameter: `po_id`, `user_id`, `payment_id`, `reason`, `expected_entry_count`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poPaymentVoid(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $void = app(PurchaseOrderPaymentRecorder::class)->void(
            $order,
            (string) $params['payment_id'],
            (string) $params['reason'],
            (int) $params['expected_entry_count'],
            User::query()->findOrFail($params['user_id']),
        );

        return ['void_id' => $void->id];
    }

    /**
     * Seperti `WorkSessionController::store()` (checkpoint 6.7a): PO dimuat dulu (route binding, bisa basi), lalu
     * `WorkSessionManager::open()` TANPA transaksi luar. Yang dikembalikan HANYA id sesi, TIDAK PERNAH token. Parameter: `po_id`,
     * `user_id`, `spk_number`, opsional `session_date` dan `skip_lookup` (probe yang melewati pencarian sesi lama).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function workSessionOpen(array $params): array
    {
        $order = PurchaseOrder::query()->findOrFail($params['po_id']);
        $by = User::query()->findOrFail($params['user_id']);
        // Penulis ASLI kecuali probe diminta (melewati pencarian sesi lama).
        $manager = (bool) ($params['skip_lookup'] ?? false) ? app(WorkSessionManagerProbe::class) : app(WorkSessionManager::class);

        if ($manager instanceof WorkSessionManagerProbe) {
            $manager->skipOpenLookup = true;
        }

        $link = $manager->open($order, (string) ($params['spk_number'] ?? 'SPK/UJI'), $params['session_date'] ?? null, $by, CarbonImmutable::now('UTC'));

        return ['session_id' => $link->session->id];
    }

    /**
     * Seperti `WorkSessionController` (Tutup): sesi dimuat dulu (bisa basi), lalu `WorkSessionManager::close()`. Parameter:
     * `session_id`, `user_id`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function workSessionClose(array $params): array
    {
        $session = WorkSession::query()->findOrFail($params['session_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $closed = app(WorkSessionManager::class)->close($session, $by, CarbonImmutable::now('UTC'));

        return ['session_id' => $closed->id, 'closed_reason' => $closed->closed_reason?->value];
    }

    /**
     * Seperti `WorkSessionController` (Terbitkan Ulang): hanya id sesi yang dikembalikan, TIDAK PERNAH token. Parameter:
     * `session_id`, `user_id`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function workSessionReissue(array $params): array
    {
        $session = WorkSession::query()->findOrFail($params['session_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $link = app(WorkSessionManager::class)->reissueLink($session, $by, CarbonImmutable::now('UTC'));

        return ['session_id' => $link->session->id];
    }

    /**
     * Seperti `PortalSignInController::store()` (checkpoint 6.7b): penukaran token lewat `PortalTokenExchange` (transaksi
     * pendek sendiri, kunci pertama = sesi lewat kunci utama). Parameter: `token`. Yang dikembalikan HANYA hasil
     * (berhasil atau varian), TIDAK PERNAH token.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function portalSignIn(array $params): array
    {
        $result = app(PortalTokenExchange::class)->exchange((string) $params['token'], CarbonImmutable::now('UTC'));

        return ['signed_in' => $result->isSignedIn(), 'variant' => $result->variant?->value];
    }

    /**
     * Kirim Hasil Sesi lewat HTTP penuh (checkpoint 6.12b, M164): `POST /portal/kirim` melewati middleware portal,
     * `PortalSubmitController`, `PortalWriteResponder`, dan `PurchaseOrderCompletion`. Parameter: `cookies` (nilai terenkripsi yang
     * didapat induk lewat penukaran token), `xsrf`. TANPA `tenant_id`: konteks tenant dipasang middleware portal sendiri.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function portalSubmitHttp(array $params): array
    {
        $request = Request::create(url('/portal/kirim'), 'POST', [], (array) $params['cookies'], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PORTAL_XSRF' => (string) $params['xsrf'],
            'CONTENT_TYPE' => 'application/json',
        ], '{}');

        return self::handleHttp($request);
    }

    /**
     * `GET /portal` dengan cookie sesi portal (checkpoint 6.12b, M166). Parameter: `cookies`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function portalPageHttp(array $params): array
    {
        return self::handleHttp(Request::create(url('/portal'), 'GET', [], (array) $params['cookies']));
    }

    /**
     * Detail PO petugas lewat HTTP penuh (checkpoint 6.12b, M166): pengguna dipasang ke guard (seperti `actingAs`) dan tenant ke
     * session (seperti `withSession`). Parameter: `po_id`, `user_id`, `session_tenant_id`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function poDetailHttp(array $params): array
    {
        $url = route('purchase-orders.show', (string) $params['po_id']);
        Auth::guard('web')->setUser(User::query()->findOrFail($params['user_id']));
        app('session')->driver()->put(TenantContext::SESSION_KEY, (string) $params['session_tenant_id']);

        return self::handleHttp(Request::create($url, 'GET'));
    }

    /**
     * Jalankan satu permintaan lewat kernel HTTP dan kembalikan status, badan, komponen halaman, serta SEMUA catatan log (level,
     * pesan, kunci konteks, potongan pesan galat). Aset Vite diganti rintisan kosong: job CI `concurrency (MySQL)` tidak membangun
     * aset.
     *
     * @return array{status: int, json: mixed, component: string|null, variant: string|null, logs: list<array{level: string, message: string, context_keys: list<string>, detail: string}>}
     */
    private static function handleHttp(Request $request): array
    {
        config([
            'app.debug' => false,
            'logging.default' => 'memory',
            'logging.channels.memory' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        ]);
        Log::forgetChannel('memory');
        /** @var TestHandler $handler */
        $handler = Log::channel('memory')->getLogger()->getHandlers()[0];

        $vite = new class
        {
            use InteractsWithContainer;

            protected Application $app;

            public function stub(Application $app): void
            {
                $this->app = $app;
                $this->withoutVite();
            }
        };
        $vite->stub(app());

        $response = app(HttpKernel::class)->handle($request);
        $content = (string) $response->getContent();
        $page = preg_match('/<script data-page="app" type="application\/json">(.*?)<\/script>/s', $content, $match) === 1
            ? json_decode($match[1], true)
            : null;

        return [
            'status' => $response->getStatusCode(),
            'json' => json_decode($content, true),
            'component' => $page['component'] ?? null,
            'variant' => $page['props']['variant'] ?? null,
            'logs' => array_values(array_map(fn (LogRecord $record): array => [
                'level' => $record->level->name,
                'message' => $record->message,
                'context_keys' => array_map('strval', array_keys($record->context)),
                'detail' => is_string($record->context['message'] ?? null) ? substr($record->context['message'], 0, 300) : '',
            ], $handler->getRecords())),
        ];
    }

    /**
     * Seperti pintu Portal 6.8b (tanpa pembungkus `ConcurrencyFailure`, supaya 1213/1205 tampak di hasil): `VendorWorkRecorder::start()`.
     * Parameter: `session_id`, `hash` (sidik token yang dibawa cookie), `asset_number`. Yang dikembalikan hanya id baris kerja.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorWorkStart(array $params): array
    {
        $item = app(VendorWorkRecorder::class)->start((string) $params['session_id'], (string) $params['hash'], (string) $params['asset_number'], CarbonImmutable::now('UTC'));

        return ['item_id' => $item->id];
    }

    /**
     * `VendorWorkRecorder::addPhoto()`. Parameter: `session_id`, `hash`, `asset_number`, `kind` (`before`|`after`), `file` (jalur
     * JPEG di disk lokal yang dibaca proses anak; TIDAK dihapus oleh pintu).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorWorkPhoto(array $params): array
    {
        $file = new UploadedFile((string) $params['file'], 'foto.jpg', 'image/jpeg', null, true);
        $photo = app(VendorWorkRecorder::class)->addPhoto((string) $params['session_id'], (string) $params['hash'], (string) $params['asset_number'], VendorWorkPhotoKind::from((string) $params['kind']), $file, CarbonImmutable::now('UTC'));

        return ['photo_id' => $photo->id];
    }

    /**
     * `VendorWorkRecorder::finish()`. Parameter: `session_id`, `hash`, `asset_number`, `data` (isian Selesai).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorWorkFinish(array $params): array
    {
        $item = app(VendorWorkRecorder::class)->finish((string) $params['session_id'], (string) $params['hash'], (string) $params['asset_number'], (array) ($params['data'] ?? []), CarbonImmutable::now('UTC'));

        return ['item_id' => $item->id];
    }

    /**
     * `WorkSessionManager::submit()` (Kirim): sesi dimuat dulu (bisa basi), lalu penulis mengunci barisnya. Parameter:
     * `session_id`, `hash`. Yang dikembalikan hanya ringkasan silang.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorWorkSubmit(array $params): array
    {
        $session = WorkSession::query()->findOrFail($params['session_id']);
        $result = app(WorkSessionManager::class)->submit($session, (string) $params['hash'], CarbonImmutable::now('UTC'));

        return ['crosscheck' => $result->crosscheck];
    }

    /**
     * `VendorWorkRecorder::propose()` (checkpoint 6.9a). Parameter: `session_id`, `hash`, `asset_number`, `data` (`status_id`, `note`).
     * Yang dikembalikan HANYA id usulan.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorPropose(array $params): array
    {
        if (isset($params['lock_wait_timeout'])) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $params['lock_wait_timeout']);
        }

        $proposal = app(VendorWorkRecorder::class)->propose((string) $params['session_id'], (string) $params['hash'], (string) $params['asset_number'], (array) ($params['data'] ?? []), CarbonImmutable::now('UTC'));

        return ['proposal_id' => $proposal->id];
    }

    /**
     * `VendorProposalDecider::approve()` / `reject()` seperti controller 6.9b: usulan dimuat dulu (route binding, bisa basi), pemutus
     * mengunci barisnya. Parameter: `method` (`approve`|`reject`), `proposal_id`, `user_id`, `note`, opsional `lock_wait_timeout` (detik; menurunkan batas tunggu kunci sesi ini, pola M20) dan `attempt` (true = dibungkus
     * {@see ConcurrencyFailure::attempt()} seperti jawaban "coba lagi" controller: kegagalan proses menjadi `process_failure`, bukan galat).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function vendorProposalDecide(array $params): array
    {
        $proposal = VendorStatusProposal::query()->findOrFail($params['proposal_id']);
        $by = User::query()->findOrFail($params['user_id']);
        $method = (string) $params['method'];

        if (isset($params['lock_wait_timeout'])) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $params['lock_wait_timeout']);
        }

        $decide = fn () => app(VendorProposalDecider::class)->{$method}($proposal, $by, (string) $params['note']);

        if ((bool) ($params['attempt'] ?? false)) {
            $saved = ConcurrencyFailure::attempt('vendor-proposal.'.$method, ['proposal_id' => $proposal->id], $decide);

            return ['proposal_id' => $proposal->id, 'process_failure' => ! $saved];
        }

        $decide();

        return ['proposal_id' => $proposal->id, 'process_failure' => false];
    }

    /**
     * Tutup Tindak Lanjut seperti FollowUpController: baris dimuat dulu (route binding, bisa basi), baru FollowUpCloser mengunci barisnya.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function followUpClose(array $params): array
    {
        $item = FollowUpItem::query()->findOrFail($params['follow_up_id']);
        $by = User::query()->findOrFail($params['user_id']);

        if (isset($params['lock_wait_timeout'])) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $params['lock_wait_timeout']);
        }

        $close = fn () => app(FollowUpCloser::class)->close($item, $by, (string) $params['note']);

        if ((bool) ($params['attempt'] ?? false)) {
            $saved = ConcurrencyFailure::attempt('follow_up.close', ['follow_up_id' => $item->id], $close);

            return ['follow_up_id' => $item->id, 'process_failure' => ! $saved];
        }

        $close();

        return ['follow_up_id' => $item->id, 'process_failure' => false];
    }

    /**
     * Seperti `users:bootstrap-admin` (D.2, G-356): pemanggilan penulis akun awal sebagai transaksi terluar. Pemeriksaan
     * kata sandi bocor memanggil jaringan, jadi di proses anak dipalsukan (badan kosong = tidak bocor). Kata sandi hanya
     * hidup di memori proses anak dan tidak ikut hasil.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function bootstrapAdmin(array $params): array
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

        $result = app(InitialAccountProvisioner::class)->bootstrapAdmin(
            (string) $params['email'],
            (string) $params['name'],
            (string) $params['password'],
            array_map('strval', (array) ($params['tenants'] ?? [])),
            (bool) ($params['allow_additional'] ?? false),
        );

        return ['email' => $result['email'], 'tenants' => $result['tenants']];
    }

    /**
     * Seperti AssetLoanReturnController: baris peminjaman dimuat dulu (route binding,
     * bisa basi), baru AssetLoanReturner mengunci aset lalu barisnya.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function returnLoan(array $params): array
    {
        $loan = AssetLoan::query()->findOrFail($params['loan_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $closed = app(AssetLoanReturner::class)->returnLoan(
            $loan,
            (string) $params['actual_return_date'],
            (string) $params['returned_by_name'],
            isset($params['return_condition_note']) ? (string) $params['return_condition_note'] : null,
            $by,
        );

        return ['loan_id' => $closed->id, 'returned_by_name' => $closed->returned_by_name];
    }

    /**
     * Seperti `BorrowerController::update()` untuk penanda Internal (checkpoint 5.8b, M58c): aturan
     * `InternalBorrowerTenant` yang SAMA dengan `SaveBorrowerRequest` dijalankan lebih dulu (dibaca tanpa
     * kunci), lalu `$borrower->update()`. Aturan gagal = `ValidationException` (bukan ditelan), jadi aksi ini
     * benar-benar menjalankan aturannya. Parameter: `borrower_id`, `internal_tenant_id` (null = cabut).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function updateBorrower(array $params): array
    {
        $borrower = Borrower::query()->findOrFail($params['borrower_id']);
        $target = $params['internal_tenant_id'] ?? null;

        Validator::make(
            ['internal_tenant_id' => $target],
            ['internal_tenant_id' => ['sometimes', 'nullable', 'string', new InternalBorrowerTenant($borrower, (bool) $borrower->is_active)]],
        )->validate();

        $borrower->update(['internal_tenant_id' => $target]);

        return ['borrower_id' => $borrower->id, 'internal_tenant_id' => $borrower->internal_tenant_id];
    }

    /**
     * INSERT baris peminjaman terbuka langsung lewat DB::table, MELANGKAHI kunci aset dan
     * seluruh aturan: dipakai untuk membuktikan UNIQUE `open_asset_id` sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function insertOpenLoanRaw(array $params): array
    {
        $id = (string) Str::uuid7();

        DB::table('asset_loans')->insert(self::rawOpenLoanRow($id, $params));

        return ['loan_id' => $id];
    }

    /**
     * Jalur yang SAMA dengan perintah backfill: `InterTenantTransferLedger::backfillLoan()` (hanya id
     * dibaca di luar transaksi, selebihnya sesudah aset terkunci; checkpoint 5.5a, G-162, G-123).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function backfillLoan(array $params): array
    {
        $row = app(InterTenantTransferLedger::class)->backfillLoan((string) $params['loan_id']);

        return ['transfer_id' => $row?->id, 'transfer_number' => $row?->transfer_number];
    }

    /**
     * `recordLoanOpened` di satu transaksi TANPA `prepare()` lebih dulu: memaksa jalur cadangan
     * baris penghitung (checkpoint 5.5a, G-161).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function recordOpenWithoutPrepare(array $params): array
    {
        $loan = AssetLoan::query()->findOrFail($params['loan_id']);
        $asset = Asset::query()->findOrFail($loan->asset_id);
        $borrower = Borrower::query()->findOrFail($loan->borrower_id);
        $by = User::query()->findOrFail($params['user_id']);

        $row = DB::transaction(fn () => app(InterTenantTransferLedger::class)->recordLoanOpened($asset, $loan, $borrower, $by));

        return ['transfer_number' => $row?->transfer_number];
    }

    /**
     * INSERT baris Buku langsung lewat DB::table, MELANGKAHI Ledger dan kunci aset: dipakai
     * membuktikan UNIQUE `asset_loan_id` sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function insertLedgerRaw(array $params): array
    {
        $id = (string) Str::uuid7();

        DB::table('inter_tenant_transfers')->insert(self::rawLedgerRow($id, $params));

        return ['transfer_id' => $id];
    }

    /**
     * Seperti pengaju hibah di controller: aset dan tenant tujuan dimuat dulu (bisa basi), baru
     * `InterTenantGrantor::request()` mengunci aset dan menilai ulang (checkpoint 5.6a).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function grantRequest(array $params): array
    {
        $asset = Asset::query()->findOrFail($params['asset_id']);
        $target = Tenant::query()->findOrFail($params['to_tenant_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $transfer = app(InterTenantGrantor::class)->request($asset, $target, $by);

        return ['transfer_id' => $transfer->id, 'transfer_number' => $transfer->transfer_number];
    }

    /**
     * Unggah BA final: baris Buku dimuat dulu (bisa basi, status Diajukan), baru Grantor mengunci
     * aset lalu baris Buku dan membaca ulang statusnya.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function grantClose(array $params): array
    {
        $transfer = InterTenantTransfer::query()->findOrFail($params['transfer_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $closed = app(InterTenantGrantor::class)->closeAtOrigin($transfer, (string) $params['ba_number'], (string) $params['document_path'], $by);

        return ['transfer_id' => $closed->id];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function grantCancel(array $params): array
    {
        $transfer = InterTenantTransfer::query()->findOrFail($params['transfer_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $cancelled = app(InterTenantGrantor::class)->cancel($transfer, (string) $params['reason'], $by);

        return ['transfer_id' => $cancelled->id];
    }

    /**
     * Tombol Terima di sisi tujuan (checkpoint 5.6b): baris Buku dimuat dulu (bisa basi, seperti pengikat rute),
     * baru penerima mengunci baris itu lewat kunci utama.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function grantOpenDraft(array $params): array
    {
        $transfer = InterTenantTransfer::query()->findOrFail($params['transfer_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $draft = app(InterTenantGrantReceiver::class)->openDraft($transfer, $by);

        return ['draft_id' => $draft->id];
    }

    /**
     * Buang draft penerima: draft dimuat dulu (bisa basi), baru penerima mengunci Buku lalu draft.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function grantDiscardDraft(array $params): array
    {
        $draft = AssetDraft::query()->findOrFail($params['draft_id']);

        app(InterTenantGrantReceiver::class)->discardDraft($draft);

        return ['discarded' => $draft->id];
    }

    /**
     * UPDATE `to_asset_id` langsung lewat DB::table, MELANGKAHI Ledger dan model: membuktikan UNIQUE
     * `to_asset_id` sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function rawSetToAsset(array $params): array
    {
        DB::table('inter_tenant_transfers')->where('id', $params['transfer_id'])->update(['to_asset_id' => $params['asset_id']]);

        return ['updated' => true];
    }

    /**
     * INSERT langkah `terbit_di_tujuan` langsung lewat DB::table: membuktikan UNIQUE (catatan, langkah)
     * sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function rawInsertReceiptStep(array $params): array
    {
        DB::table('inter_tenant_transfer_steps')->insert(self::rawReceiptStepRow((string) Str::uuid7(), $params));

        return ['inserted' => true];
    }

    /**
     * Baris langkah `terbit_di_tujuan` mentah (dipakai juga oleh penahan di test). Parameter: `transfer_id`, `user_id`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function rawReceiptStepRow(string $id, array $params): array
    {
        $transfer = DB::table('inter_tenant_transfers')->where('id', $params['transfer_id'])->first();

        return [
            'id' => $id,
            'inter_tenant_transfer_id' => $transfer->id,
            'from_tenant_id' => $transfer->from_tenant_id,
            'to_tenant_id' => $transfer->to_tenant_id,
            'step' => 'terbit_di_tujuan',
            'actor_id' => $params['user_id'],
            'occurred_at' => now(),
            'created_at' => now(),
        ];
    }

    /**
     * INSERT baris Buku Hibah langsung lewat DB::table, MELANGKAHI Grantor, Ledger, dan kunci aset:
     * membuktikan UNIQUE `open_grant_asset_id` sebagai penjaga terakhir.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function insertGrantRaw(array $params): array
    {
        $id = (string) Str::uuid7();

        DB::table('inter_tenant_transfers')->insert(self::rawGrantRow($id, $params));

        return ['transfer_id' => $id];
    }

    /**
     * Baris Buku Hibah mentah, status Diajukan (dipakai juga oleh penahan di test). Parameter:
     * `asset_id`, `to_tenant_id`, `user_id`, opsional `number`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function rawGrantRow(string $id, array $params): array
    {
        $asset = Asset::query()->withoutGlobalScopes()->findOrFail($params['asset_id']);

        return [
            'id' => $id,
            'transfer_number' => (string) ($params['number'] ?? 'RAW-'.Str::random(8)),
            'type' => 'hibah',
            'status' => 'diajukan',
            'from_tenant_id' => $asset->tenant_id,
            'to_tenant_id' => $params['to_tenant_id'],
            'from_asset_id' => $asset->id,
            'from_asset_number' => $asset->asset_number,
            'from_room_text' => 'Ruang uji',
            'item_description' => 'Barang uji',
            'ba_status' => 'draft',
            'created_by' => $params['user_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Baris Buku Pinjam mentah (dipakai juga oleh penahan di test). Parameter: `loan_id`,
     * `asset_id`, `to_tenant_id`, `number`, `user_id`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function rawLedgerRow(string $id, array $params): array
    {
        $asset = Asset::query()->withoutGlobalScopes()->findOrFail($params['asset_id']);

        return [
            'id' => $id,
            'transfer_number' => (string) ($params['number'] ?? 'RAW-'.Str::random(8)),
            'type' => 'pinjam',
            'status' => 'berjalan',
            'from_tenant_id' => $asset->tenant_id,
            'to_tenant_id' => $params['to_tenant_id'],
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $params['loan_id'],
            'from_asset_number' => $asset->asset_number,
            'from_room_text' => 'Ruang uji',
            'item_description' => 'Barang uji',
            'created_by' => $params['user_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Baris peminjaman terbuka mentah untuk uji UNIQUE (dipakai juga oleh penahan di test).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function rawOpenLoanRow(string $id, array $params): array
    {
        $asset = Asset::query()->withoutGlobalScopes()->findOrFail($params['asset_id']);

        return [
            'id' => $id,
            'tenant_id' => $asset->tenant_id,
            'asset_id' => $asset->id,
            'borrower_id' => $params['borrower_id'],
            'loan_date' => '2026-10-01',
            'planned_return_date' => '2026-10-15',
            'created_by' => $params['user_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function settle(array $params): array
    {
        $item = AssetChildItem::query()->findOrFail($params['item_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $history = app(ChildItemSettler::class)->settle($item, (array) $params['data'], $by);

        return ['history_id' => $history->id, 'period_due_date' => (string) $history->period_due_date];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function childStatus(array $params): array
    {
        $item = AssetChildItem::query()->findOrFail($params['item_id']);
        $target = MasterStatus::query()->findOrFail($params['target_id']);
        $by = User::query()->findOrFail($params['user_id']);

        $history = app(ChildItemStatusChanger::class)->changeManually(
            $item,
            $target,
            $by,
            (string) ($params['note'] ?? 'uji konkurensi'),
            (string) $params['expected_status_id'],
        );

        return ['history_id' => $history->id, 'from' => $history->from_status_id, 'to' => $history->to_status_id];
    }

    /**
     * Memanggil AssetImportController::confirm() sungguhan (bukan prosesor
     * saja): klaim atas sesi impor, kalau ada, hidup di controller. Middleware
     * tidak dijalankan; pengguna dan tenant dipasang langsung.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function importConfirm(array $params): array
    {
        $user = User::query()->findOrFail($params['user_id']);
        Auth::setUser($user);

        $request = Request::create('/aset/impor/konfirmasi', 'POST');
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);

        $response = app(AssetImportController::class)->confirm((string) $params['session']);

        return ['redirect' => $response->getTargetUrl()];
    }
}
