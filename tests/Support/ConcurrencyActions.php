<?php

namespace Tests\Support;

use App\Http\Controllers\Assets\AssetImportController;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetDraft;
use App\Models\MasterCategory;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Assets\ChildItems\ChildItemStatusChanger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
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
            'settle' => self::settle($params),
            'child_status' => self::childStatus($params),
            'import_confirm' => self::importConfirm($params),
            'move' => self::move($params),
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
