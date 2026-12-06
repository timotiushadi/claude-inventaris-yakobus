<?php

namespace App\Support\DemoData;

/**
 * Isi data contoh staging (jalur D, checkpoint D.3d, G-360). DATA MURNI: tanpa kueri, tanpa waktu sistem,
 * tanpa penulis; jumlahnya dipaku di sini dan dijaga test dengan angka literal (SY 40 aset, JP 8, AG 8).
 *
 * Penanda `[CONTOH]` ({@see self::MARKER}) ada di keterangan aset (`name_note`) dan catatan transaksi
 * (peminjaman, pemeliharaan, riwayat status). Penanda itu sekaligus KUNCI IDEMPOTEN: jalan ulang
 * menganggap aset ada bila `name_note`-nya persis sama, peminjaman bila `note`-nya sama, catatan
 * pemeliharaan bila `condition_note`-nya sama. Ruangan, Jenis Barang, dan Peminjam bernama wajar tanpa
 * penanda. Yang ditulis HANYA data bertenant: Mitra dan Donatur bersama (`PartnerSeeder`, `DonorSeeder`)
 * dipakai apa adanya dan TIDAK PERNAH dibuat di sini.
 *
 * Tanggal bisnis relatif terhadap "hari ini WIB" yang dibekukan sekali per jalan ({@see DemoRun}):
 * `*_offset` = selisih hari (negatif = lalu). Tanggal perolehan aset tetap (kalender), semuanya sebelum
 * 1 Desember 2026. Peminjam dan Peminjaman HANYA eksternal: Peminjam Internal akan menulis Buku
 * Perpindahan Antar Tenant dan tidak termasuk data contoh.
 *
 * Harga ditulis sebagai string desimal "x.yy" (aturan uang, K29): tidak ada float, `round`, atau penjumlahan di sini.
 *
 * Margin presentasi (keputusan pemilik Q10: jalankan paling lama sekitar TUJUH hari sebelum presentasi): keadaan
 * "tepat waktu" harus masih tepat waktu pada hari jalan + 7. Karena itu rencana kembali peminjaman yang tepat
 * waktu paling cepat hari jalan + 9 dan jadwal "bulan ini" jatuh {@see self::THIS_MONTH_DAYS_AHEAD} hari sesudah
 * hari jalan; yang sengaja terlambat (peminjaman 5 hari, jadwal 4 dan 12 hari) tetap terlambat. Ditegaskan
 * `DemoSeedDataTest` (DM26) dengan menggeser hari tujuh hari ke depan.
 *
 * @phpstan-type RoomSpec array{main: string, code: string, name: string}
 * @phpstan-type ItemSpec array{name: string, parent: string, sub: string}
 * @phpstan-type BorrowerSpec array{key: string, name: string, institution: string, phone: string, address: string}
 * @phpstan-type StatusSpec array{code: string, note: string}
 * @phpstan-type AssetSpec array{key: string, item: string, note: string, brand: string|null, model: string|null, room: string, division: string, unit: string, date: string, source: string, price: string, other_costs: string|null, invoice: string|null, donor: string|null, quantity: int|null, status: StatusSpec|null}
 * @phpstan-type MoveSpec array{asset: string, to: string, reason: string, cancel_reason: string|null}
 * @phpstan-type BulkMoveSpec array{asset: string, take: int, to: string, reason: string}
 * @phpstan-type ReturnSpec array{offset: int, by: string, note: string}
 * @phpstan-type LoanSpec array{asset: string, borrower: string, loan_offset: int, planned_offset: int, note: string, return: ReturnSpec|null}
 * @phpstan-type ScheduleSpec array{asset: string, type: string, value: int, basis: string, due_offset: int|null, due_this_month: bool, last_offset: int|null}
 * @phpstan-type RecordSpec array{asset: string, work_type: string, offset: int, cost: string|null, note: string, advance: bool}
 * @phpstan-type TenantSpec array{actor_email: string, rooms: list<RoomSpec>, items: list<ItemSpec>, borrowers: list<BorrowerSpec>, assets: list<AssetSpec>, moves: list<MoveSpec>, bulk_moves: list<BulkMoveSpec>, loans: list<LoanSpec>, schedules: list<ScheduleSpec>, records: list<RecordSpec>}
 */
final class DemoCatalog
{
    /** Penanda data contoh di keterangan aset dan catatan transaksi. */
    public const MARKER = '[CONTOH]';

    /** Kode status bawaan yang dipakai data contoh (selain BAIK, status awal aset baru). */
    public const STATUS_RINGAN = 'RUSAK_RINGAN';

    public const STATUS_BERAT = 'RUSAK_BERAT';

    /**
     * Jadwal "jatuh tempo bulan ini" jatuh hari jalan + 8, paling lambat hari terakhir bulan WIB ({@see DemoRun::dateWithinMonth()}).
     * Delapan (bukan lima) supaya jadwal itu belum terlambat pada hari jalan + 7. Dekat akhir bulan batas hari terakhir
     * bulan memperpendek jaraknya (tidak terhindarkan); dan bila presentasi jatuh di bulan berikutnya, kelompok
     * "bulan ini" berubah menjadi "terlambat".
     */
    public const THIS_MONTH_DAYS_AHEAD = 8;

    /** Mitra Supplier bersama (`PartnerSeeder`) untuk seluruh aset berstatus Pembelian. */
    public const SUPPLIER_NAME = 'Toko Sumber Rejeki';

    /**
     * Urutan tenant diproses: SY dulu, AG PALING AKHIR (test menaruh data nyata di AG supaya pemeriksaan
     * per-tenant yang terlambat ketahuan; fase periksa membaca ketiganya SEBELUM tulisan pertama).
     *
     * @return list<string>
     */
    public static function tenantCodes(): array
    {
        return ['SY', 'JP', 'AG'];
    }

    /**
     * @return TenantSpec
     */
    public static function forTenant(string $code): array
    {
        return match ($code) {
            'SY' => self::paroki(),
            'JP' => self::kapel(),
            'AG' => self::stasi(),
            default => throw new \InvalidArgumentException("Tenant [{$code}] tidak punya data contoh."),
        };
    }

    /**
     * Catatan transaksi atau keterangan aset dengan penanda di depan.
     */
    public static function note(string $text): string
    {
        return self::MARKER.' '.$text;
    }

    /**
     * @return TenantSpec
     */
    private static function paroki(): array
    {
        return [
            'actor_email' => 'inventaris@parokisaya.com',
            'rooms' => [
                self::room('10', '10', 'Ruang Sekretariat'),
                self::room('10', '20', 'Ruang Arsip'),
                self::room('20', '10', 'Aula Utama'),
                self::room('20', '20', 'Ruang Rapat'),
                self::room('20', '30', 'Gudang Balai'),
                self::room('30', '10', 'Panti Imam'),
                self::room('30', '20', 'Sakristi'),
                self::room('30', '30', 'Ruang Umat'),
                self::room('30', '40', 'Balkon Koor'),
                self::room('30', '50', 'Ruang Operator'),
                self::room('40', '10', 'Ruang Tamu'),
                self::room('40', '20', 'Dapur'),
                self::room('50', '10', 'Area Parkir'),
                self::room('50', '20', 'Rumah Genset'),
            ],
            'items' => [
                self::item('Kursi Lipat', '010', 'Kursi'),
                self::item('Kursi Umat', '010', 'Kursi'),
                self::item('Meja Rapat', '010', 'Meja'),
                self::item('Lemari Arsip', '010', 'Lemari/Rak & Penyimpanan'),
                self::item('Mixer Audio', '030', 'Audio & Sound System'),
                self::item('Speaker Aktif', '030', 'Audio & Sound System'),
                self::item('Mikrofon Nirkabel', '030', 'Audio & Sound System'),
                self::item('Proyektor', '030', 'Visual & Proyeksi'),
                self::item('Layar Proyektor', '030', 'Visual & Proyeksi'),
                self::item('AC Split', '030', 'Pendingin & Sirkulasi'),
                self::item('Kipas Angin', '030', 'Pendingin & Sirkulasi'),
                self::item('Komputer Kantor', '030', 'Komputer & Peripheral'),
                self::item('Printer', '030', 'Komputer & Peripheral'),
                self::item('Kamera CCTV', '040', 'CCTV & Jaringan'),
                self::item('Organ Elektrik', '060', 'Alat Musik Liturgi'),
                self::item('Piala Misa', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Sibori', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Monstrans', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Kandelar', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Kasula', '070', 'Jubah & Kain Liturgi'),
                self::item('Alba', '070', 'Jubah & Kain Liturgi'),
                self::item('Taplak Altar', '070', 'Jubah & Kain Liturgi'),
                self::item('Dispenser', '090', 'Peralatan Dapur & Rumah Tangga'),
                self::item('APAR', '100', 'Alat Keselamatan'),
                self::item('Genset', '140', 'Instalasi Listrik & Mekanikal'),
            ],
            'borrowers' => [
                self::borrower('petrus', 'Lingkungan St. Petrus', 'Lingkungan Paroki', '0812-0000-0001', 'Jl. Contoh No. 1'),
                self::borrower('omk', 'OMK Paroki', 'Orang Muda Katolik', '0812-0000-0002', 'Jl. Contoh No. 2'),
                self::borrower('sekolah-minggu', 'Sekolah Minggu', 'Pendampingan Anak', '0812-0000-0003', 'Jl. Contoh No. 3'),
            ],
            'assets' => [
                self::asset('kasula-putih', 'Kasula', 'Kasula putih', '30-20', '2014-04-12', '2500000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('alba-imam', 'Alba', 'Alba imam', '30-20', '2016-09-03', '1200000.00', division: 'Liturgi', donor: 'Bapak Hartono'),
                self::asset('taplak-altar', 'Taplak Altar', 'Taplak altar putih', '30-10', '2021-03-20', '800000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('piala-misa', 'Piala Misa', 'Piala misa perak', '30-10', '2008-06-15', '15000000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('sibori', 'Sibori', 'Sibori emas', '30-20', '2010-11-07', '9500000.00', division: 'Liturgi', donor: 'Bapak Hartono'),
                self::asset('monstrans', 'Monstrans', 'Monstrans', '30-20', '2012-03-25', '22000000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('kandelar', 'Kandelar', 'Kandelar altar', '30-10', '2018-04-01', '3500000.00', division: 'Liturgi', donor: 'Bapak Hartono'),
                self::asset('organ', 'Organ Elektrik', 'Organ elektrik koor', '30-40', '2019-07-10', '18500000.00', brand: 'Yamaha', model: 'PSR-SX700', division: 'Liturgi', donor: 'Bapak Hartono'),
                self::asset('mixer-audio', 'Mixer Audio', 'Mixer audio 16 kanal', '30-50', '2020-02-18', '6500000.00', brand: 'Yamaha', model: 'MG16XU', division: 'Liturgi', invoice: 'CONTOH/INV/2020/014'),
                self::asset('speaker-a', 'Speaker Aktif', 'Speaker aktif A', '30-30', '2020-02-18', '5200000.00', brand: 'JBL', model: 'EON715', division: 'Liturgi', invoice: 'CONTOH/INV/2020/014'),
                self::asset('speaker-b', 'Speaker Aktif', 'Speaker aktif B', '30-30', '2020-02-18', '5200000.00', brand: 'JBL', model: 'EON715', division: 'Liturgi', invoice: 'CONTOH/INV/2020/014'),
                self::asset('mikrofon-a', 'Mikrofon Nirkabel', 'Mikrofon nirkabel A', '30-10', '2022-06-30', '2800000.00', brand: 'Shure', model: 'BLX24', division: 'Liturgi', invoice: 'CONTOH/INV/2022/031'),
                self::asset('mikrofon-b', 'Mikrofon Nirkabel', 'Mikrofon nirkabel B', '30-10', '2022-06-30', '2800000.00', brand: 'Shure', model: 'BLX24', division: 'Liturgi', invoice: 'CONTOH/INV/2022/031'),
                self::asset('proyektor-a', 'Proyektor', 'Proyektor aula A', '20-10', '2021-08-05', '6800000.00', brand: 'Epson', model: 'EB-X49', invoice: 'CONTOH/INV/2021/022'),
                self::asset('proyektor-b', 'Proyektor', 'Proyektor aula B', '20-10', '2021-08-05', '6800000.00', brand: 'Epson', model: 'EB-X49', invoice: 'CONTOH/INV/2021/022'),
                self::asset('layar-proyektor', 'Layar Proyektor', 'Layar proyektor aula', '20-10', '2021-08-05', '1500000.00', invoice: 'CONTOH/INV/2021/022'),
                self::asset('ac-split-a', 'AC Split', 'AC split aula', '20-10', '2017-05-22', '5600000.00', brand: 'Daikin', model: 'FTV25', otherCosts: '350000.00', invoice: 'CONTOH/INV/2017/009'),
                self::asset('ac-split-b', 'AC Split', 'AC split ruang rapat', '20-20', '2017-05-22', '5600000.00', brand: 'Daikin', model: 'FTV25', otherCosts: '350000.00', invoice: 'CONTOH/INV/2017/009', status: self::status(self::STATUS_RINGAN, 'Kurang dingin, perlu isi freon')),
                self::asset('kipas-angin', 'Kipas Angin', 'Kipas angin sekretariat', '10-10', '2015-10-09', '450000.00', brand: 'Maspion', invoice: 'CONTOH/INV/2015/041', status: self::status(self::STATUS_RINGAN, 'Baling-baling bergetar')),
                self::asset('komputer-kantor', 'Komputer Kantor', 'Komputer kantor sekretariat', '10-10', '2023-01-16', '9200000.00', brand: 'Dell', model: 'OptiPlex 3080', invoice: 'CONTOH/INV/2023/002'),
                self::asset('printer', 'Printer', 'Printer sekretariat', '10-10', '2022-03-04', '2400000.00', brand: 'Epson', model: 'L3210', invoice: 'CONTOH/INV/2022/008', status: self::status(self::STATUS_BERAT, 'Head printer rusak, tidak ekonomis diperbaiki')),
                self::asset('kamera-cctv', 'Kamera CCTV', 'Kamera CCTV area parkir', '50-10', '2026-03-18', '1350000.00', brand: 'Hikvision', model: 'DS-2CD1023', invoice: 'CONTOH/INV/2026/005'),
                self::asset('dispenser', 'Dispenser', 'Dispenser dapur pastoran', '40-20', '2025-12-09', '1250000.00', brand: 'Sanken', model: 'HWD-760', invoice: 'CONTOH/INV/2025/047'),
                // Diperoleh 2025 (bukan 2026): pemeliharaan terakhirnya hari jalan - 360 tidak boleh mendahului perolehan.
                self::asset('apar', 'APAR', 'APAR ruang umat', '30-30', '2025-01-20', '650000.00', brand: 'Yamato', model: 'Powder 6 kg', invoice: 'CONTOH/INV/2025/001'),
                self::asset('genset', 'Genset', 'Genset gereja', '50-20', '2016-07-19', '14500000.00', brand: 'Honda', model: 'EP2500CX', otherCosts: '750000.00', invoice: 'CONTOH/INV/2016/017'),
                self::asset('kursi-lipat-a', 'Kursi Lipat', 'Kursi lipat A', '20-30', '2018-02-12', '180000.00', invoice: 'CONTOH/INV/2018/003'),
                self::asset('kursi-lipat-b', 'Kursi Lipat', 'Kursi lipat B', '20-30', '2018-02-12', '180000.00', invoice: 'CONTOH/INV/2018/003'),
                self::asset('meja-rapat-a', 'Meja Rapat', 'Meja rapat A', '20-20', '2013-09-30', '2200000.00', invoice: 'CONTOH/INV/2013/026'),
                self::asset('meja-rapat-b', 'Meja Rapat', 'Meja rapat B', '20-20', '2013-09-30', '2200000.00', invoice: 'CONTOH/INV/2013/026'),
                self::asset('lemari-arsip', 'Lemari Arsip', 'Lemari arsip besi', '10-20', '2011-05-17', '1850000.00', invoice: 'CONTOH/INV/2011/012'),
                // Input Massal: sepuluh kursi umat dalam SATU draft (nomor berurutan, satu transaksi).
                self::asset('kursi-umat', 'Kursi Umat', 'Kursi umat', '30-30', '2020-09-01', '320000.00', brand: 'Chitose', division: 'Liturgi', invoice: 'CONTOH/INV/2020/052', quantity: 10),
            ],
            'moves' => [
                self::move('proyektor-b', '20-20', 'Kebutuhan Acara'),
                self::move('kursi-lipat-b', '20-10', 'Penataan Ulang'),
                // Dipindahkan lalu dikoreksi: aset kembali ke ruangan asal, riwayat menyimpan keduanya.
                self::move('komputer-kantor', '10-20', 'Realokasi Divisi', cancelReason: 'Pengembalian ke Lokasi Asal'),
            ],
            'bulk_moves' => [
                ['asset' => 'kursi-umat', 'take' => 4, 'to' => '30-40', 'reason' => 'Kebutuhan Acara'],
            ],
            'loans' => [
                // Tepat waktu: rencana kembali paling cepat hari jalan + 9 (margin presentasi, lihat docblock kelas).
                self::loan('proyektor-a', 'omk', -3, 9, 'Pinjam proyektor untuk rekoleksi OMK'),
                self::loan('speaker-a', 'petrus', -2, 10, 'Pinjam speaker untuk doa lingkungan'),
                // Terlambat: dipinjam 20 hari lalu, rencana kembali 5 hari lalu (terlambat 5 hari).
                self::loan('mikrofon-b', 'sekolah-minggu', -20, -5, 'Pinjam mikrofon untuk kegiatan Sekolah Minggu'),
                self::loan('layar-proyektor', 'omk', -30, -23, 'Pinjam layar untuk retret OMK', return: ['offset' => -24, 'by' => 'Ketua OMK', 'note' => 'Dikembalikan dalam kondisi baik']),
                self::loan('kursi-lipat-a', 'petrus', -45, -40, 'Pinjam kursi lipat untuk pesta lingkungan', return: ['offset' => -39, 'by' => 'Ibu Marta', 'note' => 'Dikembalikan lengkap']),
            ],
            'schedules' => [
                // Terlambat (2): AC aula 12 hari, genset 4 hari.
                self::schedule('ac-split-a', 'month', 3, 'due', dueOffset: -12, lastOffset: -102),
                self::schedule('genset', 'month', 1, 'due', dueOffset: -4, lastOffset: -34),
                // Jatuh tempo bulan ini (2): hari jalan + 8, paling lambat hari terakhir bulan (THIS_MONTH_DAYS_AHEAD).
                self::schedule('ac-split-b', 'month', 3, 'due', dueThisMonth: true, lastOffset: -90),
                self::schedule('apar', 'year', 1, 'due', dueThisMonth: true, lastOffset: -360),
                // Nanti (2): organ; CCTV mulai terlambat lalu dimajukan oleh catatan pemeliharaannya.
                self::schedule('organ', 'year', 1, 'due', dueOffset: 90, lastOffset: -275),
                self::schedule('kamera-cctv', 'month', 6, 'due', dueOffset: -20),
            ],
            'records' => [
                self::record('ac-split-a', 'Servis Rutin', -102, 'Servis rutin AC aula', cost: '350000.00'),
                self::record('ac-split-b', 'Perbaikan', -15, 'Cek kebocoran freon AC ruang rapat', cost: '450000.00'),
                self::record('genset', 'Servis Rutin', -34, 'Ganti oli dan filter genset', cost: '750000.00'),
                self::record('kamera-cctv', 'Pembersihan', -10, 'Bersihkan lensa dan periksa kabel CCTV', advance: true),
            ],
        ];
    }

    /**
     * @return TenantSpec
     */
    private static function kapel(): array
    {
        return [
            'actor_email' => 'admin@parokisaya.com',
            'rooms' => [
                self::room('70', '10', 'Ruang Kapel'),
                self::room('70', '20', 'Sakristi Kapel'),
                self::room('70', '30', 'Gudang Kapel'),
            ],
            'items' => [
                self::item('Kursi Lipat', '010', 'Kursi'),
                self::item('Speaker Aktif', '030', 'Audio & Sound System'),
                self::item('Mikrofon Nirkabel', '030', 'Audio & Sound System'),
                self::item('Proyektor', '030', 'Visual & Proyeksi'),
                self::item('Kipas Angin', '030', 'Pendingin & Sirkulasi'),
                self::item('Piala Misa', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Kasula', '070', 'Jubah & Kain Liturgi'),
                self::item('Kotak P3K', '100', 'Alat Kesehatan'),
            ],
            'borrowers' => [
                self::borrower('komunitas', 'Komunitas Orang Muda Kapel', 'Orang Muda Katolik', '0812-0000-0011', 'Jl. Contoh No. 11'),
            ],
            'assets' => [
                self::asset('jp-kursi-lipat', 'Kursi Lipat', 'Kursi lipat kapel', '70-30', '2019-04-10', '170000.00', invoice: 'CONTOH/INV/2019/003'),
                self::asset('jp-speaker', 'Speaker Aktif', 'Speaker aktif kapel', '70-10', '2021-10-02', '3400000.00', brand: 'JBL', model: 'EON712', division: 'Liturgi', invoice: 'CONTOH/INV/2021/018'),
                self::asset('jp-mikrofon', 'Mikrofon Nirkabel', 'Mikrofon nirkabel kapel', '70-10', '2021-10-02', '1900000.00', brand: 'Shure', model: 'BLX14', division: 'Liturgi', invoice: 'CONTOH/INV/2021/018', status: self::status(self::STATUS_RINGAN, 'Mikrofon mati sebelah')),
                self::asset('jp-proyektor', 'Proyektor', 'Proyektor kapel', '70-10', '2022-11-23', '5900000.00', brand: 'Epson', model: 'EB-E01', invoice: 'CONTOH/INV/2022/044'),
                self::asset('jp-kipas', 'Kipas Angin', 'Kipas angin kapel', '70-10', '2020-01-15', '380000.00', brand: 'Miyako', invoice: 'CONTOH/INV/2020/002'),
                self::asset('jp-piala', 'Piala Misa', 'Piala misa kapel', '70-20', '2015-12-24', '8000000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('jp-kasula', 'Kasula', 'Kasula hijau kapel', '70-20', '2017-06-18', '2000000.00', division: 'Liturgi', donor: 'Keluarga Santoso'),
                self::asset('jp-p3k', 'Kotak P3K', 'Kotak P3K kapel', '70-20', '2025-05-05', '275000.00', unit: 'wadah_set', invoice: 'CONTOH/INV/2025/011'),
            ],
            'moves' => [
                self::move('jp-kursi-lipat', '70-10', 'Kebutuhan Acara'),
            ],
            'bulk_moves' => [],
            'loans' => [
                self::loan('jp-proyektor', 'komunitas', -6, 9, 'Pinjam proyektor untuk pertemuan komunitas'),
            ],
            'schedules' => [
                self::schedule('jp-kipas', 'month', 6, 'due', dueOffset: -15, lastOffset: -195),
            ],
            'records' => [
                self::record('jp-kipas', 'Pembersihan', -195, 'Bersihkan kipas dan lumasi as'),
            ],
        ];
    }

    /**
     * @return TenantSpec
     */
    private static function stasi(): array
    {
        return [
            'actor_email' => 'admin@parokisaya.com',
            'rooms' => [
                self::room('60', '10', 'Ruang Ibadat Stasi'),
                self::room('60', '20', 'Ruang Pertemuan'),
                self::room('60', '30', 'Gudang Stasi'),
            ],
            'items' => [
                self::item('Kursi Lipat', '010', 'Kursi'),
                self::item('Meja Rapat', '010', 'Meja'),
                self::item('Speaker Aktif', '030', 'Audio & Sound System'),
                self::item('Mikrofon Nirkabel', '030', 'Audio & Sound System'),
                self::item('Kipas Angin', '030', 'Pendingin & Sirkulasi'),
                self::item('Piala Misa', '070', 'Perlengkapan Altar & Ibadat'),
                self::item('Mesin Potong Rumput', '110', 'Peralatan Kerja'),
                self::item('Tangga Lipat', '110', 'Peralatan Kerja'),
            ],
            'borrowers' => [
                self::borrower('kelompok-doa', 'Kelompok Doa Stasi', 'Kelompok Doa', '0812-0000-0021', 'Jl. Contoh No. 21'),
            ],
            'assets' => [
                self::asset('ag-kursi-lipat', 'Kursi Lipat', 'Kursi lipat stasi', '60-30', '2017-08-08', '165000.00', invoice: 'CONTOH/INV/2017/006'),
                self::asset('ag-meja-rapat', 'Meja Rapat', 'Meja rapat stasi', '60-20', '2016-03-02', '1500000.00', invoice: 'CONTOH/INV/2016/004'),
                self::asset('ag-speaker', 'Speaker Aktif', 'Speaker aktif stasi', '60-10', '2020-07-07', '3100000.00', brand: 'Polytron', division: 'Liturgi', invoice: 'CONTOH/INV/2020/029'),
                self::asset('ag-mikrofon', 'Mikrofon Nirkabel', 'Mikrofon nirkabel stasi', '60-10', '2020-07-07', '1700000.00', division: 'Liturgi', invoice: 'CONTOH/INV/2020/029'),
                self::asset('ag-kipas', 'Kipas Angin', 'Kipas angin stasi', '60-20', '2018-12-20', '350000.00', invoice: 'CONTOH/INV/2018/021'),
                self::asset('ag-piala', 'Piala Misa', 'Piala misa stasi', '60-10', '2011-09-18', '7000000.00', division: 'Liturgi', donor: 'Bapak Hartono'),
                self::asset('ag-mesin-rumput', 'Mesin Potong Rumput', 'Mesin potong rumput stasi', '60-30', '2023-04-03', '2750000.00', brand: 'Honda', model: 'GX35', invoice: 'CONTOH/INV/2023/015'),
                self::asset('ag-tangga', 'Tangga Lipat', 'Tangga lipat aluminium', '60-30', '2014-10-25', '450000.00', invoice: 'CONTOH/INV/2014/008'),
            ],
            'moves' => [
                self::move('ag-kursi-lipat', '60-10', 'Kebutuhan Acara'),
            ],
            'bulk_moves' => [],
            'loans' => [
                self::loan('ag-speaker', 'kelompok-doa', -4, 9, 'Pinjam speaker untuk doa kelompok'),
            ],
            'schedules' => [
                self::schedule('ag-mesin-rumput', 'month', 3, 'due', dueOffset: -9, lastOffset: -99),
            ],
            'records' => [
                self::record('ag-mesin-rumput', 'Servis Rutin', -99, 'Servis mesin potong rumput', cost: '200000.00'),
            ],
        ];
    }

    /**
     * @return RoomSpec
     */
    private static function room(string $main, string $code, string $name): array
    {
        return ['main' => $main, 'code' => $code, 'name' => $name];
    }

    /**
     * @return ItemSpec
     */
    private static function item(string $name, string $parent, string $sub): array
    {
        return ['name' => $name, 'parent' => $parent, 'sub' => $sub];
    }

    /**
     * @return BorrowerSpec
     */
    private static function borrower(string $key, string $name, string $institution, string $phone, string $address): array
    {
        return ['key' => $key, 'name' => $name, 'institution' => $institution, 'phone' => $phone, 'address' => $address];
    }

    /**
     * @return StatusSpec
     */
    private static function status(string $code, string $note): array
    {
        return ['code' => $code, 'note' => self::note($note)];
    }

    /**
     * Satu aset contoh. `$room` = "{kode lokasi utama}-{kode ruangan}". Sumber perolehan: Donasi bila `$donor` terisi,
     * selain itu Pembelian dari Mitra Supplier bersama dengan `$invoice` (nota bertanda CONTOH).
     *
     * @param  StatusSpec|null  $status
     * @return AssetSpec
     */
    private static function asset(
        string $key,
        string $item,
        string $note,
        string $room,
        string $date,
        string $price,
        ?string $brand = null,
        ?string $model = null,
        string $division = 'Admin',
        string $unit = 'benda_sendiri',
        ?string $otherCosts = null,
        ?string $invoice = null,
        ?string $donor = null,
        ?int $quantity = null,
        ?array $status = null,
    ): array {
        return [
            'key' => $key,
            'item' => $item,
            'note' => self::note($note),
            'brand' => $brand,
            'model' => $model,
            'room' => $room,
            'division' => $division,
            'unit' => $unit,
            'date' => $date,
            'source' => $donor === null ? 'pembelian' : 'donasi',
            'price' => $price,
            'other_costs' => $otherCosts,
            'invoice' => $donor === null ? $invoice : null,
            'donor' => $donor,
            'quantity' => $quantity,
            'status' => $status,
        ];
    }

    /**
     * @return MoveSpec
     */
    private static function move(string $asset, string $to, string $reason, ?string $cancelReason = null): array
    {
        return ['asset' => $asset, 'to' => $to, 'reason' => $reason, 'cancel_reason' => $cancelReason];
    }

    /**
     * @param  ReturnSpec|null  $return
     * @return LoanSpec
     */
    private static function loan(string $asset, string $borrower, int $loanOffset, int $plannedOffset, string $note, ?array $return = null): array
    {
        return [
            'asset' => $asset,
            'borrower' => $borrower,
            'loan_offset' => $loanOffset,
            'planned_offset' => $plannedOffset,
            'note' => self::note($note),
            'return' => $return === null ? null : [...$return, 'note' => self::note($return['note'])],
        ];
    }

    /**
     * @return ScheduleSpec
     */
    private static function schedule(string $asset, string $type, int $value, string $basis, ?int $dueOffset = null, bool $dueThisMonth = false, ?int $lastOffset = null): array
    {
        return [
            'asset' => $asset,
            'type' => $type,
            'value' => $value,
            'basis' => $basis,
            'due_offset' => $dueOffset,
            'due_this_month' => $dueThisMonth,
            'last_offset' => $lastOffset,
        ];
    }

    /**
     * @return RecordSpec
     */
    private static function record(string $asset, string $workType, int $offset, string $note, ?string $cost = null, bool $advance = false): array
    {
        return [
            'asset' => $asset,
            'work_type' => $workType,
            'offset' => $offset,
            'cost' => $cost,
            'note' => self::note($note),
            'advance' => $advance,
        ];
    }
}
