<?php

/*
 * Jalur D (issue #323): server deploy memakai MariaDB, yang menulis pelanggaran UNIQUE sebagai
 * "for key 'nama_indeks'", sedangkan MySQL 8 menulis "for key 'tabel.nama_indeks'". Pencocokan
 * yang menuntut awalan tabel lolos di MySQL tetapi menjadi halaman galat di MariaDB.
 */

use App\Support\Assets\AssetLoanRecorder;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\Finder\Finder;

test('unique violation matchers accept the MariaDB message form', function (string $class, string $method, string $index) {
    $violation = fn (string $key) => new UniqueConstraintViolationException(
        'mysql', 'insert into `x` (`id`) values (?)', [], new RuntimeException("SQLSTATE[23000]: 1062 Duplicate entry 'a' for key '{$key}'"),
    );

    expect($class::$method($violation($index)))->toBeTrue()
        ->and($class::$method($violation('indeks_lain_unique')))->toBeFalse();
})->with([
    'loan' => [AssetLoanRecorder::class, 'isOpenLoanUniqueViolation', 'asset_loans_open_asset_id_unique'],
    'schedule' => [MaintenanceScheduleEditor::class, 'isAssetUniqueViolation', 'ams_asset_unique'],
    'to asset' => [InterTenantTransferLedger::class, 'isToAssetUniqueViolation', 'itt_to_asset_id_unique'],
    'open grant' => [InterTenantTransferLedger::class, 'isOpenGrantUniqueViolation', 'itt_open_grant_asset_unique'],
    'ledger loan' => [InterTenantTransferLedger::class, 'isLoanUniqueViolation', 'itt_asset_loan_id_unique'],
]);

test('app code never requires a table prefix before a unique index name', function () {
    $offenders = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        // Komentar dibuang: docblock boleh mengutip bentuk pesan MySQL.
        $code = implode('', array_map(
            fn (array|string $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
            token_get_all($file->getContents()),
        ));

        if (preg_match('/[\'"][a-z_]+\.[a-z_]+_unique[\'"]/', $code) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
