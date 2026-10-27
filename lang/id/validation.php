<?php

/*
|--------------------------------------------------------------------------
| Pesan Validasi
|--------------------------------------------------------------------------
|
| Sengaja TIDAK lengkap. Hanya aturan yang benar-benar dipakai sampai
| checkpoint 2.5 yang diterjemahkan; kunci lain jatuh ke berkas bawaan framework
| lewat APP_FALLBACK_LOCALE=en. Menerjemahkan seluruh berkas sekarang berarti
| merawat ratusan baris untuk aturan yang belum satu pun dipanggil.
|
| Tambahkan terjemahan saat aturannya mulai dipakai, bukan sebelumnya.
|
*/

return [

    'after' => ':attribute harus setelah :date.',
    'array' => ':attribute harus berupa daftar.',
    'between' => [
        'numeric' => ':attribute harus di antara :min dan :max.',
    ],
    'before' => ':attribute harus sebelum :date.',
    'before_or_equal' => ':attribute tidak boleh melewati :date.',
    'boolean' => ':attribute harus bernilai ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi yang dimasukkan salah.',
    'date_format' => ':attribute harus berupa tanggal yang sah.',
    'decimal' => ':attribute paling banyak memakai :decimal angka di belakang koma.',
    'email' => ':attribute harus berupa alamat email yang sah.',
    'enum' => ':attribute yang dipilih tidak dikenal.',
    'exists' => ':attribute yang dipilih tidak tersedia.',
    'image' => ':attribute harus berupa gambar.',
    'in' => ':attribute yang dipilih tidak dikenal.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'file' => ':attribute harus berupa berkas.',
    'max' => [
        'array' => ':attribute paling banyak :max.',
        'file' => ':attribute tidak boleh lebih dari :max KB.',
        'numeric' => ':attribute tidak boleh lebih dari :max.',
        'string' => ':attribute tidak boleh lebih dari :max karakter.',
    ],
    'min' => [
        'array' => ':attribute minimal berisi :min.',
        'numeric' => ':attribute minimal :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'mimes' => ':attribute harus berupa berkas jenis: :values.',
    'numeric' => ':attribute harus berupa angka.',
    'prohibited' => ':attribute tidak boleh diubah.',
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah dipakai.',
    'uploaded' => ':attribute gagal diunggah.',
    'uuid' => ':attribute tidak dikenal.',

    'custom' => [
        'item_name' => [
            'duplicate' => 'Sudah ada Jenis Barang dengan nama yang sama di Sub-kategori ini (huruf besar/kecil dan spasi diabaikan).',
            'inactive_category' => 'Sub-kategori ini nonaktif, jadi belum dapat diberi Jenis Barang baru.',
        ],
        'division_name' => [
            'duplicate' => 'Sudah ada Divisi dengan nama yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'work_type_name' => [
            'duplicate' => 'Sudah ada Jenis Pekerjaan dengan nama yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'transfer_reason_name' => [
            'duplicate' => 'Sudah ada Alasan Pemindahan dengan nama yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'borrower_name' => [
            'duplicate' => 'Sudah ada Peminjam dengan nama yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'borrower_internal' => [
            'unknown_tenant' => 'Tenant sasaran Peminjam Internal tidak ditemukan atau tidak aktif.',
            'own_tenant' => 'Peminjam Internal tidak boleh menunjuk tenant yang sedang aktif; pilih tenant lain.',
            'already_taken' => 'Sudah ada Peminjam Internal yang aktif untuk tenant sasaran itu.',
            'has_open_loans' => 'Penanda Internal tidak dapat diubah atau dicabut selama Peminjam ini masih punya peminjaman yang belum dikembalikan.',
        ],
        'partner_name' => [
            'duplicate' => 'Sudah ada Mitra dengan nama perusahaan yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'donor_name' => [
            'duplicate' => 'Sudah ada Donatur dengan nama yang sama (huruf besar/kecil dan spasi diabaikan).',
        ],
        'custom_field' => [
            'duplicate' => 'Sudah ada Custom Field dengan nama yang sama di kategori ini.',
            'type_locked' => 'Tipe data tidak dapat diubah karena field ini sudah dipakai aset.',
            'options_distinct' => 'Pilihan tidak boleh kembar (huruf besar/kecil diabaikan).',
            'options_required' => 'Isi 2 sampai 20 pilihan, satu per baris.',
        ],
        'category_code' => [
            'format' => 'Kode kategori harus tiga digit kelipatan sepuluh, 010 sampai 990.',
            'locked' => 'Kode kategori sudah dipakai pada nomor aset dan tidak dapat diubah.',
        ],
        'main_location_code' => [
            'format' => 'Kode Lokasi Utama harus dua digit kelipatan sepuluh, 10 sampai 90.',
            'reserved' => 'Kode 99 dicadangkan untuk placeholder "Tidak Diketahui" (BR-159).',
            'duplicate' => 'Kode ini sudah dipakai tenant lain — deret kode Lokasi Utama bersifat global.',
        ],
        'room_code' => [
            'format' => 'Kode sub-lokasi harus dua digit.',
            'duplicate' => 'Kode sub-lokasi ini sudah dipakai di Lokasi Utama yang sama.',
        ],
        'room_main_location' => [
            'invalid' => 'Lokasi Utama yang dipilih tidak tersedia.',
        ],
        'location_characteristic' => [
            'invalid' => 'Baris karakteristik ini bukan milik Ruangan ini.',
        ],
        // Ubah Status Aset (SCR-C16, checkpoint 4.4a); dipilih lewat AssetStatusException::reason.
        'status_id' => [
            'same_status' => 'Aset sudah berstatus ini. Pilih status yang berbeda.',
            'target_inactive' => 'Status yang dipilih tidak aktif atau sudah dibuang, tidak dapat dipilih.',
            'owned_by_process_target' => 'Status ini hanya dipasang oleh proses resminya (audit, penghapusan, hibah, atau penggantian), tidak dapat dipilih manual.',
            'owned_by_process_source' => 'Aset ini sedang dipegang proses resminya (audit, penghapusan, hibah, atau penggantian), jadi statusnya tidak dapat diubah manual dari sini.',
            'rejected' => 'Perubahan status ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        'note' => [
            'note_required' => 'Catatan wajib diisi untuk perubahan status manual.',
        ],
        // Pesan khusus tanggal Item Anak Tipe A (checkpoint 4.5a): rentang yang didukung 2000-2099.
        'due_date' => [
            'after' => 'Tenggat tidak boleh sebelum tahun 2000.',
            'before' => 'Tenggat harus sebelum tahun 2100.',
            'date_format' => 'Tenggat harus berupa tanggal yang sah.',
        ],
        'paid_date' => [
            'after' => 'Tanggal bayar tidak boleh sebelum tahun 2000.',
            'before_or_equal' => 'Tanggal bayar tidak boleh melewati hari ini.',
            'date_format' => 'Tanggal bayar harus berupa tanggal yang sah.',
        ],
        'period_due_date' => [
            'after' => 'Tenggat yang dituntaskan tidak sah.',
            'date_format' => 'Tenggat yang dituntaskan tidak sah.',
        ],
        // Item Anak Tipe A (FR-07, checkpoint 4.5a); dipilih lewat ChildItemException::reason.
        'child_item' => [
            'asset_locked' => 'Aset ini sedang dipegang proses resminya (audit, penghapusan, hibah, atau penggantian), jadi Item Anak hanya dapat dibaca, tidak dapat ditambah, diubah, atau dituntaskan.',
            'type_unsupported' => 'Tindakan ini tidak berlaku untuk tipe Item Anak tersebut: penuntasan hanya untuk Tipe A (Kewajiban Berjadwal), perubahan status hanya untuk Tipe B (Komponen Fisik).',
            // Komponen Fisik, Tipe B (checkpoint 4.5b).
            'component_locked' => 'Komponen ini berstatus yang dipegang proses resminya (audit, penghapusan, hibah, atau penggantian), jadi tidak dapat diubah dari sini.',
            'unit_unavailable' => 'Satuan Hitung belum dipilih atau sudah tidak aktif.',
            'quantity_invalid' => 'Jumlah harus bilangan bulat 1 sampai 999.',
            'status_unavailable' => 'Status yang dipilih tidak tersedia. Pilih status lain yang aktif.',
            'same_status' => 'Komponen sudah berstatus ini. Pilih status yang berbeda.',
            'target_unavailable' => 'Status yang dipilih tidak aktif atau sudah dibuang, tidak dapat dipilih.',
            'target_owned_by_process' => 'Status ini hanya dipasang oleh proses resminya (audit, penghapusan, hibah, atau penggantian), tidak dapat dipilih manual.',
            'stale_status' => 'Status komponen sudah berubah, kemungkinan diubah orang lain. Muat ulang halaman, lalu periksa status terbaru.',
            'note_required' => 'Catatan wajib diisi untuk perubahan status komponen.',
            'already_settled' => 'Kewajiban ini sudah tuntas dan tidak punya tenggat berikutnya, jadi tidak dapat dituntaskan lagi.',
            'stale_period' => 'Tenggat yang dituntaskan sudah berubah, kemungkinan sudah dituntaskan sebelumnya. Muat ulang halaman, lalu periksa tenggat terbaru.',
            'paid_in_future' => 'Tanggal bayar tidak boleh melewati hari ini.',
            'due_date_locked' => 'Tenggat pertama tidak dapat diubah setelah kewajiban pernah dituntaskan.',
            'invalid_interval' => 'Nilai interval harus bilangan bulat 1 sampai 100.',
            'basis_required' => 'Pilih basis hitung tenggat berikutnya: dari tenggat atau dari tanggal bayar.',
            'inactive' => 'Kewajiban ini nonaktif, jadi tidak dapat dituntaskan. Aktifkan kembali lebih dulu.',
            'date_out_of_range' => 'Tanggal hasil perhitungan melewati batas yang didukung (paling lambat 31 Desember 2099). Periksa tenggat dan nilai intervalnya.',
            'cost_invalid' => 'Biaya harus berupa angka nol atau lebih dengan paling banyak dua angka di belakang koma.',
            'rejected' => 'Perubahan Item Anak ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        // Jadwal Pemeliharaan (FR-12 Jalur A, checkpoint 6.2a); dipilih lewat MaintenanceScheduleException::reason.
        // `conflict` tampil sebagai toast (`ui.maintenance_schedule.flash.conflict`); `rejected` hanya jatuhan
        // `translationKey()` bila `reason` kosong (salah jalur kode). Pesan `next_due_*`/`last_*` dipasang per request.
        'maintenance_schedule' => [
            'asset_locked' => 'Aset ini sedang dipegang proses resminya (audit, penghapusan, hibah, atau penggantian), jadi jadwal pemeliharaannya tidak dapat diubah. Jadwal yang masih aktif tetap dapat dinonaktifkan.',
            'invalid_interval' => 'Nilai interval harus bilangan bulat 1 sampai 100.',
            'basis_required' => 'Pilih basis hitung tenggat berikutnya: dari tenggat atau dari tanggal pemeliharaan terakhir.',
            'date_out_of_range' => 'Tanggal harus ada di kalender dan berada antara 1 Januari 2000 sampai 31 Desember 2099.',
            'last_in_future' => 'Tanggal pemeliharaan terakhir tidak boleh melewati hari ini.',
            'due_not_after_last' => 'Tenggat pemeliharaan berikutnya harus setelah tanggal pemeliharaan terakhir.',
            'conflict' => 'Jadwal pemeliharaan aset ini sudah dibuat oleh pengguna lain. Muat ulang halaman, lalu periksa jadwal terbaru.',
            'rejected' => 'Perubahan jadwal pemeliharaan ditolak. Muat ulang halaman lalu coba lagi.',
            'next_due_after' => 'Tenggat pemeliharaan tidak boleh sebelum tahun 2000.',
            'next_due_before' => 'Tenggat pemeliharaan harus sebelum tahun 2100.',
            'next_due_format' => 'Tenggat pemeliharaan harus berupa tanggal yang sah.',
            'last_after' => 'Tanggal pemeliharaan terakhir tidak boleh sebelum tahun 2000.',
            'last_before' => 'Tanggal pemeliharaan terakhir harus sebelum tahun 2100.',
            'last_format' => 'Tanggal pemeliharaan terakhir harus berupa tanggal yang sah.',
        ],
        // Catat Pemeliharaan Internal (FR-12 Jalur A, checkpoint 6.3a); dipilih lewat MaintenanceRecordException::reason.
        // `schedule_changed` berupa konflik (toast `ui.maintenance_record.flash.schedule_changed`, 409 untuk JSON) dan
        // juga dipakai request untuk `expected_next_due_at` yang hilang/rusak; `rejected` hanya jatuhan `translationKey()`
        // bila `reason` kosong. `date_required`, `note_too_long`, `photo_*` dipasang per request.
        'maintenance_record' => [
            'asset_locked' => 'Aset ini sedang dipegang proses resminya (audit, penghapusan, hibah, atau penggantian), jadi pemeliharaan tidak dapat dicatat.',
            'work_type_unavailable' => 'Jenis Pekerjaan belum dipilih, tidak aktif, atau sudah dibuang. Pilih Jenis Pekerjaan lain.',
            'date_required' => 'Tanggal pemeliharaan wajib diisi.',
            'date_out_of_range' => 'Tanggal pemeliharaan harus tanggal kalender yang sah antara 1 Januari 2000 sampai 31 Desember 2099.',
            'date_in_future' => 'Tanggal pemeliharaan tidak boleh melewati hari ini.',
            'cost_invalid' => 'Biaya harus berupa angka nol atau lebih dengan paling banyak dua angka di belakang koma.',
            'note_too_long' => 'Catatan kondisi paling banyak :max karakter.',
            'photo_type' => 'Foto harus berupa berkas gambar (JPG, PNG, atau WebP).',
            'photo_size' => 'Ukuran foto paling besar :max MB.',
            'photo_size_kb' => 'Ukuran foto paling besar :max KB.',
            'no_active_schedule' => 'Aset ini tidak punya jadwal pemeliharaan yang aktif, jadi tidak ada jadwal yang dapat diperbarui. Hilangkan centang "Perbarui jadwal".',
            'schedule_changed' => 'Jadwal pemeliharaan aset ini sudah berubah sejak dialog dibuka. Muat ulang halaman, lalu periksa jadwal terbaru.',
            'older_than_last' => 'Tanggal pemeliharaan lebih awal dari pemeliharaan terakhir yang tercatat di jadwal, jadi jadwal tidak dapat diperbarui. Hilangkan centang "Perbarui jadwal" atau perbaiki tanggalnya.',
            'schedule_unreachable' => 'Tenggat berikutnya melewati batas yang didukung (31 Desember 2099), jadi jadwal tidak dapat diperbarui.',
            'rejected' => 'Pencatatan pemeliharaan ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        // Pemindahan Aset Permanen (SCR-F02, checkpoint 5.1a); dipilih lewat AssetTransferException::reason.
        // `stale_location` dan `rejected` dicadangkan: layar memakai toast `ui.asset_transfer.flash.stale_location`
        // dan `rejected` hanya jatuhan `translationKey()` bila `reason` kosong (salah jalur kode).
        'asset_transfer' => [
            'stale_location' => 'Lokasi aset sudah berubah, kemungkinan dipindahkan orang lain. Periksa lokasi terbaru lalu ulangi.',
            'status_locked' => 'Aset berstatus yang mengunci transaksi, jadi tidak dapat dipindahkan.',
            'on_loan' => 'Aset sedang dipinjam, jadi tidak dapat dipindahkan. Selesaikan pengembaliannya lebih dulu.',
            'in_active_purchase_order' => 'Aset sedang berada dalam Purchase Order yang masih berjalan, jadi tidak dapat dipindahkan.',
            'destination_unavailable' => 'Ruangan tujuan belum dipilih, tidak aktif, atau sudah dibuang. Pilih Ruangan lain yang aktif.',
            'destination_placeholder' => 'Ruangan "Tidak Diketahui" bukan tujuan pemindahan. Pilih Ruangan yang sebenarnya.',
            'same_location' => 'Aset sudah berada di Ruangan ini. Pilih Ruangan tujuan yang berbeda.',
            'reason_unavailable' => 'Alasan pemindahan belum dipilih, tidak aktif, atau sudah dibuang. Pilih alasan lain.',
            'audit_confirmation_required' => 'Periode Stock Opname sedang berjalan. Pemindahan harus dikonfirmasi lebih dulu.',
            // Koreksi Pemindahan (SCR-F09, checkpoint 5.2). Hanya `already_cancelled` yang cadangan (muncul bila
            // dua koreksi berlomba); `transfer_not_latest` dipakai sebagai alasan tombol nonaktif
            // lewat `messageFor`. Konflik di layar memakai toast `ui.movement_correction.flash.*`.
            'cancellation_not_correctable' => 'Baris pembatalan tidak dapat dikoreksi lagi. Bila aset perlu dipindah, lakukan pemindahan baru.',
            'transfer_not_latest' => 'Hanya pemindahan terbaru aset yang dapat dikoreksi, dan pemindahan ini bukan lagi yang terbaru.',
            'already_cancelled' => 'Pemindahan ini sudah dikoreksi sebelumnya.',
            'origin_unavailable' => 'Ruangan asal pemindahan ini sudah tidak aktif atau sudah dibuang, jadi aset tidak dapat dikembalikan ke sana. Lakukan pemindahan baru ke Ruangan lain.',
            'origin_placeholder' => 'Ruangan asal pemindahan ini adalah "Tidak Diketahui", jadi aset tidak dapat dikembalikan ke sana. Lakukan pemindahan baru ke Ruangan yang sebenarnya.',
            'rejected' => 'Pemindahan ditolak. Muat ulang halaman lalu coba lagi.',
            // Pemindahan Massal (SCR-F03, 5.3): sengaja netral, tidak membedakan "tidak ada" dari "tenant lain".
            'asset_unavailable' => 'Aset tidak ditemukan.',
        ],
        // Peminjaman dan Pengembalian Aset (checkpoint 5.4a); dipilih lewat AssetLoanException::reason.
        // `already_on_loan` dan `already_returned` berupa konflik (409 / toast info); `rejected` hanya
        // jatuhan `translationKey()` bila `reason` kosong (salah jalur kode).
        'asset_loan' => [
            'already_on_loan' => 'Aset ini sudah tercatat sedang dipinjam. Periksa status peminjaman terbaru.',
            'already_returned' => 'Peminjaman ini sudah dikembalikan sebelumnya.',
            'status_locked' => 'Aset berstatus yang mengunci transaksi, jadi tidak dapat dipinjamkan.',
            'in_active_purchase_order' => 'Aset sedang berada dalam Purchase Order yang masih berjalan, jadi tidak dapat dipinjamkan.',
            'borrower_unavailable' => 'Peminjam belum dipilih, tidak aktif, atau sudah dibuang. Pilih Peminjam lain.',
            'internal_tenant_inactive' => 'Tenant tujuan Peminjam Internal ini sedang nonaktif; peminjaman tidak dapat dicatat. Pilih Peminjam lain.',
            'loan_date_in_future' => 'Tanggal pinjam tidak boleh melewati hari ini.',
            'planned_before_loan' => 'Tanggal rencana kembali tidak boleh sebelum tanggal pinjam.',
            'return_in_future' => 'Tanggal kembali tidak boleh melewati hari ini.',
            'return_before_loan' => 'Tanggal kembali tidak boleh sebelum tanggal pinjam.',
            'date_out_of_range' => 'Tanggal harus ada di kalender dan berada antara 1 Januari 2000 sampai 31 Desember 2099.',
            'rejected' => 'Peminjaman ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        // Hibah Antar Tenant sisi asal (checkpoint 5.6a); dipilih lewat InterTenantGrantException::reason.
        // `grant_already_*` berupa konflik (409 / toast info); sisanya larangan atau isian (422).
        'inter_tenant_grant' => [
            'grant_already_open' => 'Aset ini sudah punya hibah yang masih berjalan. Periksa Buku Antar Tenant.',
            'grant_already_closed' => 'BA Hibah ini sudah diunggah sebelumnya.',
            'grant_already_cancelled' => 'Hibah ini sudah dibatalkan.',
            // Sisi tujuan (checkpoint 5.6b).
            'grant_not_awaiting_receipt' => 'Hibah ini belum atau tidak lagi menunggu diterima. Periksa Buku Antar Tenant.',
            'grant_already_received' => 'Hibah ini sudah diterima sebelumnya.',
            'receiver_tenant_inactive' => 'Tenant ini sedang nonaktif, jadi hibah belum dapat diterima. Hibah menunggu sampai tenant aktif lagi.',
            'status_not_grantable' => 'Aset yang sudah dihapus, dinonaktifkan karena diganti, atau sedang dalam proses penghapusan tidak dapat dihibahkan.',
            'already_granted' => 'Aset ini sudah berstatus Dihibahkan.',
            'on_loan' => 'Aset sedang dipinjam. Kembalikan dulu sebelum dihibahkan.',
            'in_active_purchase_order' => 'Aset sedang berada dalam Purchase Order yang masih berjalan, jadi tidak dapat dihibahkan.',
            'target_tenant_unavailable' => 'Tenant tujuan tidak tersedia atau sedang nonaktif. Pilih tenant lain.',
            'same_tenant' => 'Tenant tujuan tidak boleh sama dengan tenant aktif.',
            'acquisition_date_incomplete' => 'Tanggal perolehan aset belum lengkap. Lengkapi tanggal perolehan dulu sebelum dihibahkan.',
            'ba_number_required' => 'Nomor BA wajib diisi.',
            'document_required' => 'Berkas BA final wajib diunggah.',
            'cancel_reason_required' => 'Alasan pembatalan wajib diisi.',
            'cancel_reason_too_long' => 'Alasan pembatalan terlalu panjang (maksimal 1000 karakter).',
            'rejected' => 'Proses hibah ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        // Purchase Order (checkpoint 6.5a); dipilih lewat PurchaseOrderException::reason. `asset_in_active_po`,
        // `po_changed`, `stale_revision`, dan `not_draft` berupa konflik (409 / toast `ui.purchase_order.flash.*`).
        'purchase_order' => [
            'sequence_exhausted' => 'Nomor urut PO tahun ini sudah habis (9999). Hubungi Admin.',
            'transition_not_allowed' => 'Status PO ini tidak dapat diubah ke status yang diminta.',
            'asset_in_active_po' => 'Salah satu aset sudah berada dalam Purchase Order lain yang masih berjalan.',
            'po_changed' => 'Isi PO berubah selagi diproses. Muat ulang halaman lalu coba lagi.',
            'stale_revision' => 'PO ini sudah diubah orang lain. Muat ulang halaman lalu coba lagi.',
            'not_draft' => 'PO ini bukan lagi Draft, jadi isinya tidak dapat diubah.',
            'rejected' => 'Proses PO ditolak. Muat ulang halaman lalu coba lagi.',
        ],
        // Pesan khusus bentuk isian request Hibah (StoreGrantRequest, UploadGrantDocumentRequest); tidak dipilih lewat reason.
        'inter_tenant_grant_form' => [
            'to_tenant_required' => 'Tenant tujuan belum dipilih.',
            'to_tenant_invalid' => 'Tenant tujuan tidak ditemukan.',
            'ba_number_max' => 'Nomor BA terlalu panjang (maksimal 100 karakter).',
            'document_invalid' => 'Berkas BA harus berupa PDF, JPG, atau PNG.',
            'document_too_large' => 'Berkas BA terlalu besar atau gagal diunggah.',
        ],
        'invoice' => [
            'file_missing' => 'Berkas invoice tidak ditemukan. Unggah ulang.',
            'no_asset_line' => 'Pilih minimal satu baris untuk dijadikan aset.',
            'too_many_units' => 'Paling banyak :max unit dalam satu kali simpan.',
            'total_mismatch' => 'Jumlah seluruh baris tidak sama dengan nilai invoice.',
        ],
        'asset' => [
            'item_unavailable' => 'Jenis Barang belum dipilih atau sudah tidak aktif.',
            'acquisition_date' => 'Tanggal perolehan wajib lengkap (tanggal, bulan, tahun) dan berada antara 1 Januari 1950 sampai hari ini.',
            'room_unavailable' => 'Ruangan belum dipilih atau sudah tidak aktif.',
            'division_unavailable' => 'Divisi Pengelola belum dipilih atau sudah tidak aktif.',
            'supplier_unavailable' => 'Mitra peran Supplier belum dipilih atau sudah tidak aktif.',
            'donor_unavailable' => 'Donatur yang dipilih tidak tersedia.',
            'photo_required' => 'Kategori ini wajib foto. Unggah minimal satu foto.',
            // Edit Aset (SCR-C11, checkpoint 4.4b).
            'item_other_subcategory' => 'Jenis Barang harus dari Sub-kategori yang sama dengan aset ini.',
            'acquisition_partial' => 'Isi tahun saja, atau tanggal, bulan, dan tahun sekaligus. Bulan dan tahun tanpa tanggal tidak dapat disimpan.',
            'acquisition_incomplete' => 'Aset ini sudah punya tanggal perolehan lengkap, jadi tanggal, bulan, dan tahun tidak boleh dikosongkan sebagian.',
            'acquisition_year' => 'Tahun perolehan harus antara 1950 dan tahun ini.',
            'acquisition_date_invalid' => 'Tanggal perolehan tidak ada di kalender, sebelum tahun 1950, atau melewati hari ini.',
            'stale' => 'Data aset ini sudah diubah orang lain. Muat ulang halaman, lalu ulangi perubahan Anda.',
            'restricted_by_grant' => 'Aset ini berasal dari hibah antar tenant, jadi sumber perolehan dan tanggal perolehannya tidak dapat diubah.',
            'restricted_by_status' => 'Aset berstatus :status sedang dipegang proses resminya, jadi bagian ini tidak dapat diubah. Hanya keterangan, Custom Field, dan foto yang boleh diubah.',
            'photo_last_required' => 'Kategori ini wajib foto. Foto terakhir tidak dapat dihapus; unggah foto pengganti lebih dulu.',
            'photo_limit' => 'Foto aset paling banyak :max.',
        ],
    ],

    'attributes' => [
        'code' => 'Kode',
        'default_tax_group' => 'Kelompok Pajak',
        'default_useful_life_years' => 'Umur ekonomis',
        'dihitung_aset_aktif' => 'Penanda dihitung aset aktif',
        'email' => 'Alamat email',
        'ids' => 'Pilihan',
        'ids.*' => 'Pilihan',
        'is_active' => 'Status aktif',
        'data_type' => 'Tipe data',
        'is_required' => 'Penanda wajib',
        'options' => 'Pilihan',
        'options.*' => 'Pilihan',
        'photo' => 'Foto',
        'main_location_id' => 'Lokasi Utama induk',
        'sort_order' => 'Urutan',
        'keyword' => 'Kata kunci',
        'master_unit_id' => 'Satuan Hitung',
        'mengunci_transaksi' => 'Penanda mengunci transaksi',
        'name' => 'Nama',
        'institution' => 'Instansi/Paroki asal',
        'phone' => 'Nomor telepon',
        'address' => 'Alamat',
        'master_item_id' => 'Jenis Barang',
        'name_note' => 'Keterangan',
        'brand' => 'Merek',
        'model_type' => 'Tipe',
        'serial_number' => 'Nomor seri',
        'quantity' => 'Jumlah unit',
        'bulk_units.*.location_id' => 'Ruangan unit',
        'bulk_units.*.serial_number' => 'Nomor seri unit',
        'acquired_day' => 'Tanggal perolehan',
        'acquired_month' => 'Bulan perolehan',
        'acquired_year' => 'Tahun perolehan',
        'location_id' => 'Ruangan',
        'to_location_id' => 'Ruangan tujuan',
        'master_transfer_reason_id' => 'Alasan pemindahan',
        'expected_location_id' => 'Lokasi saat ini',
        'audit_period_confirmed' => 'Konfirmasi pemindahan saat Periode Audit',
        'borrower_id' => 'Peminjam',
        'loan_date' => 'Tanggal pinjam',
        'planned_return_date' => 'Tanggal rencana kembali',
        'actual_return_date' => 'Tanggal kembali',
        'returned_by_name' => 'Nama pengembali',
        'return_condition_note' => 'Catatan kondisi saat kembali',
        'division_id' => 'Divisi Pengelola',
        'unit_type' => 'Bentuk barang',
        'purchase_price' => 'Harga barang',
        'other_costs' => 'Biaya lain-lain',
        'useful_life_years' => 'Umur ekonomis',
        'tax_group' => 'Kelompok Pajak',
        'acquisition_source' => 'Sumber perolehan',
        'invoice_number' => 'Nomor nota',
        'purchase_date' => 'Tanggal pembelian',
        'mitra_id' => 'Mitra (Supplier)',
        'donor_id' => 'Donatur',
        'photos' => 'Foto',
        'photos.*' => 'Foto',
        'invoice' => 'Berkas invoice',
        'total' => 'Nilai invoice',
        'lines' => 'Rincian invoice',
        'lines.*.name' => 'Uraian',
        'lines.*.quantity' => 'Jumlah',
        'lines.*.amount' => 'Jumlah harga',
        'needs_maintenance_schedule' => 'Perlu Jadwal Maintenance',
        'password' => 'Kata sandi',
        'password_confirmation' => 'Kata sandi',
        'requires_photo' => 'Wajib Foto',
        'tax_group_reviewed' => 'Penanda Review Kelompok Pajak',
        'wajib_diaudit' => 'Penanda wajib diaudit',
        'updated_at' => 'Waktu data dimuat',
        'remove_photos' => 'Foto yang dihapus',
        'primary_photo' => 'Foto utama',
        'status_id' => 'Status baru',
        'master_status_id' => 'Status',
        'expected_status_id' => 'Status saat ini',
        'note' => 'Catatan',
        'type' => 'Tipe Item Anak',
        'interval_type' => 'Jenis interval',
        'interval_value' => 'Nilai interval',
        'interval_basis' => 'Basis hitung',
        'next_due_at' => 'Tenggat pemeliharaan',
        'last_maintained_at' => 'Pemeliharaan terakhir',
        'due_date' => 'Tenggat',
        'paid_date' => 'Tanggal bayar',
        'period_due_date' => 'Tenggat yang dituntaskan',
        'cost' => 'Biaya',
        'q' => 'Kata pencarian',
        'year_from' => 'Tahun awal',
        'year_to' => 'Tahun akhir',
    ],

];
