#!/usr/bin/env bash
# Skrip SERVER deploy (jalur D, checkpoint D.3, ADR-0015, ROADMAP G-357).
#
# Dijalankan di server lewat SSH oleh .github/workflows/deploy.yml (diunggah bersama paket rilis ke
# $DEPLOY_PATH/incoming/ pada setiap deploy, jadi selalu versi commit yang sama dengan paketnya):
#
#   env DEPLOY_PATH=... PHP_BIN=... DOCROOT_PATH=... APP_URL=... EXPECT_ENV=staging RELEASE_MARKER=... \
#     bash remote.sh <prepare|activate|rollback|cleanup> [id-rilis]
#
# RELEASE_MARKER (hanya `prepare`, D.4a, ROADMAP G-362): nonce acak per deploy, 32 heksadesimal huruf kecil, dibangkitkan
# runner (`openssl rand -hex 16`). Ditulis ke releases/<id>/RELEASE_MARKER (izin 640, DI LUAR public/) dan disajikan rute
# `GET /up/release`, sehingga runner dapat membuktikan bahwa jawaban datang dari kode rilis BARU (PHP menyimpan cache jalur
# beberapa menit sesudah `current` berganti; rilis lama menjawab `/up` dengan 200 yang sama). Paket tidak pernah membawanya.
#
#   prepare <id>   periksa RELEASE_MARKER dan tautan docroot (di AWAL, sebelum menyentuh apa pun), ekstrak paket, tulis
#                  penanda rilis, tautkan .env dan storage dari shared/, deploy:preflight, optimize, cadangan basis data (bila ada
#                  shared/.my.cnf), migrate --force, storage:link, lalu izin yang dibaca web server (711 rantai,
#                  755/644 public/; lihat apply_release_modes).
#                  Rilis BELUM aktif. Gagal = rilis yang setengah jadi dibuang; `current` tidak disentuh.
#   activate <id>  periksa tautan docroot LAGI, pasang izin rilis (idempoten), lalu ganti `current` secara ATOMIK
#                  (ln + mv -T; tidak pernah ada saat `current` hilang). Rilis lama dicatat di shared/previous_release.
#   rollback       pasang izin rilis tujuan (rilis lama bisa lahir 750/640), lalu kembalikan `current` ke
#                  shared/previous_release secara atomik. HANYA kode: migrasi
#                  TIDAK digulung balik (rancang migrasi "tambah dulu, hapus belakangan").
#   cleanup        simpan 5 rilis terbaru (ditambah target `current` dan previous_release), buang paket
#                  incoming/ dan sisa *.tmp.
#
# Aturan: tanpa mode xtrace (pencetak setiap perintah) dan tanpa mencetak jalur absolut. Log Actions repo ini PUBLIK, sedangkan jalur
# server memuat nama pengguna hosting. Pesan hanya menyebut nama relatif (releases/<id>, shared/.env).
# PHP SELALU lewat $PHP_BIN (CLI bawaan SSH di server tujuan PHP 8.2, bukan 8.4); tidak pernah `php`.
set -euo pipefail
umask 027
export LC_ALL=C

readonly KEEP_RELEASES=5
readonly KEEP_BACKUPS=7
readonly RELEASE_ID_PATTERN='^[0-9]{14}-[0-9a-f]{12}$'
readonly RELEASE_MARKER_PATTERN='^[0-9a-f]{32}$'
readonly RELEASE_MARKER_FILE='RELEASE_MARKER'

die() {
    echo "GAGAL: $*" >&2
    exit 1
}

info() {
    echo "==> $*"
}

warn() {
    echo "PERINGATAN: $*" >&2
}

# ---------------------------------------------------------------- validasi masukan

# Jalur lingkungan: absolut, hanya karakter aman, tanpa segmen titik-titik.
require_safe_path() {
    local name=$1 value=${2:-}
    [[ -n $value ]] || die "$name kosong"
    [[ $value =~ ^/[A-Za-z0-9._/-]+$ ]] || die "$name memuat karakter yang tidak diizinkan"
    case $value in
        */../* | */.. | */./* | */. | *//* | */) die "$name memuat segmen yang tidak diizinkan" ;;
    esac
}

# DEPLOY_PATH harus persis <HOME>/apps/<nama> (nama huruf kecil, angka, tanda hubung), di bawah HOME fisik.
require_deploy_path() {
    require_safe_path DEPLOY_PATH "${DEPLOY_PATH:-}"
    [[ -n ${HOME:-} ]] || die "HOME kosong"

    local parent name home_real
    [[ $DEPLOY_PATH =~ ^(/.+)/apps/([a-z0-9-]+)$ ]] || die "DEPLOY_PATH harus berbentuk <HOME>/apps/<nama>"
    parent=${BASH_REMATCH[1]}
    name=${BASH_REMATCH[2]}
    home_real=$(realpath -m -- "$HOME")

    [[ $(realpath -m -- "$parent") == "$home_real" ]] || die "DEPLOY_PATH harus berada langsung di bawah HOME"
    [[ $(realpath -m -- "$DEPLOY_PATH") == "$home_real/apps/$name" ]] || die "DEPLOY_PATH harus berada langsung di bawah HOME/apps"
}

require_php() {
    require_safe_path PHP_BIN "${PHP_BIN:-}"
    [[ -x $PHP_BIN ]] || die "PHP_BIN tidak dapat dijalankan"
    "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' || die "PHP_BIN harus PHP 8.4 atau lebih baru"
}

require_app_url() {
    [[ ${APP_URL:-} =~ ^https://[A-Za-z0-9.-]+$ ]] || die "APP_URL harus berbentuk https://host (tanpa jalur)"
}

require_expect_env() {
    EXPECT_ENV=${EXPECT_ENV:-staging}
    [[ $EXPECT_ENV =~ ^(staging|production)$ ]] || die "EXPECT_ENV harus staging atau production"
}

require_release_id() {
    local id=${1:-}
    [[ $id =~ $RELEASE_ID_PATTERN ]] || die "id rilis tidak sah (bentuk: YYYYmmddHHMMSS-sha12)"
}

# Penanda rilis wajib persis 32 heksadesimal huruf kecil (nonce `openssl rand -hex 16`). Nilainya tidak pernah dicetak:
# pesan galat hanya menyebut aturannya.
require_release_marker() {
    [[ ${RELEASE_MARKER:-} =~ $RELEASE_MARKER_PATTERN ]] || die "RELEASE_MARKER wajib 32 karakter heksadesimal huruf kecil"
}

# Izin berkas tidak lebih longgar dari $2 (oktal), mis. 640: bit apa pun di luar batas = gagal.
require_mode_at_most() {
    local file=$1 limit=$2 label=$3 mode
    mode=$(stat -c %a -- "$file")
    (((8#$mode & ~8#$limit) == 0)) || die "izin $label ($mode) lebih longgar dari $limit"
}

# ---------------------------------------------------------------- tata letak

init_layout() {
    releases="$DEPLOY_PATH/releases"
    shared="$DEPLOY_PATH/shared"
    incoming="$DEPLOY_PATH/incoming"
    backups="$DEPLOY_PATH/backups"
    current="$DEPLOY_PATH/current"
}

# id rilis dari target tautan `current` ("releases/<id>"); kosong bila belum ada.
current_release_id() {
    local target id
    if [[ -L $current ]]; then
        target=$(readlink -- "$current")
        id=${target##*/}
        [[ $id =~ $RELEASE_ID_PATTERN ]] || die "current menunjuk ke target yang tidak dikenal"
        echo "$id"
    elif [[ -e $current ]]; then
        die "current bukan tautan"
    fi
}

# Ganti `current` ke releases/<id> secara atomik: tautan sementara lalu rename(2) di atas `current`.
# JANGAN diganti dengan rm lalu ln: di antaranya `current` hilang dan permintaan masuk mendapat 404.
swap_current() {
    local id=$1
    ln -sfn -- "releases/$id" "$DEPLOY_PATH/current.next"
    mv -Tf -- "$DEPLOY_PATH/current.next" "$current"
}

# Hapus berkas terlama dari pola glob di $1 hingga tersisa $3. Urutan glob (LC_ALL=C) = urutan waktu
# karena id rilis dan nama cadangan diawali cap waktu.
prune_oldest() {
    local dir=$1 pattern=$2 keep=$3
    local -a files=()
    shopt -s nullglob
    # shellcheck disable=SC2206 # glob disengaja: $pattern harus mengembang (nama berkas aman, tanpa spasi)
    files=("$dir"/$pattern)
    shopt -u nullglob

    local excess=$((${#files[@]} - keep)) i
    for ((i = 0; i < excess; i++)); do
        rm -f -- "${files[i]}"
    done
}

# ---------------------------------------------------------------- izin yang dibaca web server

# Web server hosting berjalan di grup `apache`, BUKAN di grup berkas pemilik (home berizin `drwx--x--- pemilik apache`):
# baginya hanya bit "other" yang berlaku di bawah home. Dengan `umask 027` rilis lahir 750/640 dan web server tidak dapat
# menelusuri rantai ke public/ (jawabannya 404 statis bawaan hosting untuk SEMUA jalur, bukan 403; ROADMAP G-359,
# issue #331). Karena itu izin rantai dipasang eksplisit, bukan diwarisi dari umask:
#
#   711  releases, releases/<id>, shared, shared/storage, shared/storage/app   (hanya menelusuri, tanpa daftar isi)
#   755  shared/storage/app/public (HANYA folder itu sendiri; isinya memakai izin buatan Laravel)
#   755/644  seluruh pohon releases/<id>/public (folder / berkas)
#
# Selebihnya TETAP tertutup bagi "other" (app/, config/, vendor/, bootstrap/cache yang memuat konfigurasi ter-cache,
# shared/.env 600, shared/.my.cnf 600, backups/): 711 pada folder induk hanya membiarkan nama anak yang dikenal ditelusuri,
# sedangkan anaknya sendiri (750) menolak. JANGAN diganti `chmod -R` pada rilis atau shared: itu membuka rahasia.
# Tautan simbolik tidak pernah diikuti: setiap folder rantai wajib folder biasa, dan find dipakai tanpa -L (tujuan
# public/storage di shared/ tidak tersentuh oleh find). Idempoten; chmod gagal = die (rilis tidak boleh aktif tanpa izin ini).
set_dir_mode() {
    local mode=$1 dir=$2 label=$3
    [[ -d $dir && ! -L $dir ]] || die "$label bukan folder biasa"
    chmod "$mode" -- "$dir" || die "chmod $mode pada $label gagal"
}

apply_release_modes() {
    local id=$1
    local release="$releases/$id"

    [[ -d $release && ! -L $release ]] || die "rilis $id tidak ada"

    set_dir_mode 711 "$releases" "releases"
    set_dir_mode 711 "$release" "releases/$id"
    set_dir_mode 711 "$shared" "shared"
    set_dir_mode 711 "$shared/storage" "shared/storage"
    set_dir_mode 711 "$shared/storage/app" "shared/storage/app"
    set_dir_mode 755 "$shared/storage/app/public" "shared/storage/app/public"

    # Titik awal find = folder biasa (diperiksa di sini); public/storage adalah tautan simbolik, jadi bukan -type d dan
    # tidak dimasuki (-P adalah bawaan, ditulis eksplisit supaya tidak diganti -L).
    set_dir_mode 755 "$release/public" "releases/$id/public"
    find -P "$release/public" -type d -exec chmod 755 -- {} + || die "chmod 755 pada folder di releases/$id/public gagal"
    find -P "$release/public" -type f -exec chmod 644 -- {} + || die "chmod 644 pada berkas di releases/$id/public gagal"
}

# Docroot tidak pernah diubah otomatis: tautan yang salah = gagal. Diperiksa di AWAL prepare (sebelum paket
# diekstrak, preflight, dan migrasi: docroot yang salah baru ketahuan di activate berarti skema sudah berubah
# untuk rilis yang tidak pernah aktif) dan lagi di activate (keadaan docroot dapat berubah di antaranya).
require_docroot_link() {
    require_safe_path DOCROOT_PATH "${DOCROOT_PATH:-}"

    if [[ -L $DOCROOT_PATH ]]; then
        [[ $(readlink -- "$DOCROOT_PATH") == "$DEPLOY_PATH/current/public" ]] \
            || die "docroot adalah tautan ke tempat lain; harus menunjuk ke current/public milik DEPLOY_PATH (lihat runbook)"
    elif [[ -e $DOCROOT_PATH ]]; then
        die "docroot adalah folder biasa, bukan tautan ke current/public (lihat runbook, langkah symlink)"
    else
        die "docroot tidak ada (buat tautan ke current/public lebih dulu; lihat runbook)"
    fi
}

# ---------------------------------------------------------------- prepare

failed_dir=""

discard_failed_release() {
    local code=$?
    if ((code != 0)) && [[ -n $failed_dir ]]; then
        rm -rf -- "$failed_dir"
        echo "Rilis yang gagal disiapkan dibuang; current tidak berubah." >&2
    fi
}

read_env_value() {
    local key=$1 value
    value=$(sed -n "s/^${key}=//p" "$shared/.env" | tail -n 1 | tr -d '\r')
    value=${value#\"}
    value=${value%\"}
    value=${value#\'}
    value=${value%\'}
    echo "$value"
}

backup_database() {
    local id=$1 dumper database
    local cnf="$shared/.my.cnf" out="$backups/$id.sql.gz"

    if [[ ! -f $cnf ]]; then
        if [[ $EXPECT_ENV == production ]]; then
            die "shared/.my.cnf wajib di produksi (cadangan sebelum migrasi)"
        fi
        warn "shared/.my.cnf tidak ada: migrasi dijalankan TANPA cadangan basis data."
        return 0
    fi

    require_mode_at_most "$cnf" 600 "shared/.my.cnf"

    dumper=$(command -v mariadb-dump || command -v mysqldump || true)
    [[ -n $dumper ]] || die "mariadb-dump atau mysqldump tidak ditemukan"

    database=$(read_env_value DB_DATABASE)
    [[ $database =~ ^[A-Za-z0-9_]+$ ]] || die "DB_DATABASE di shared/.env kosong atau tidak sah"

    info "cadangan basis data -> backups/$id.sql.gz"
    mkdir -p -- "$backups"
    # --defaults-extra-file WAJIB argumen pertama. Sandi basis data hanya ada di .my.cnf (izin 600), tidak di argumen.
    if ! (
        umask 077
        "$dumper" --defaults-extra-file="$cnf" --single-transaction --quick --no-tablespaces "$database" | gzip -c >"$out.tmp"
    ); then
        rm -f -- "$out.tmp"
        die "cadangan basis data gagal; migrasi tidak dijalankan"
    fi
    mv -- "$out.tmp" "$out"
    chmod 600 -- "$out"
    prune_oldest "$backups" '*.sql.gz' "$KEEP_BACKUPS"
}

cmd_prepare() {
    local id=${1:-}
    require_release_id "$id"
    # Penanda diperiksa SEBELUM apa pun disentuh (docroot, shared/, ekstrak): rilis tanpa penanda sah tidak boleh lahir.
    require_release_marker
    require_deploy_path
    require_php
    require_app_url
    require_expect_env
    init_layout
    require_docroot_link

    local release="$releases/$id" package="$incoming/release-$id.tar.gz"

    [[ -f $shared/.env ]] || die "shared/.env tidak ada (lihat docs/deploy/runbook-staging.md)"
    require_mode_at_most "$shared/.env" 640 "shared/.env"
    [[ -f $package ]] || die "paket rilis tidak ditemukan di incoming/"
    [[ ! -e $release && ! -L $release ]] || die "rilis $id sudah ada"

    mkdir -p -- "$releases" "$backups" \
        "$shared/storage/app/public" "$shared/storage/app/private" \
        "$shared/storage/framework/cache/data" "$shared/storage/framework/sessions" \
        "$shared/storage/framework/views" "$shared/storage/logs"

    # Dari sini rilis (atau .tmp-nya) milik kita: dibuang bila langkah mana pun gagal.
    trap discard_failed_release EXIT
    failed_dir="$release.tmp"
    rm -rf -- "$failed_dir"
    mkdir -- "$failed_dir"

    info "ekstrak releases/$id"
    # --no-same-permissions: izin hasil ekstrak SELALU dikurangi umask 027 (juga bila dijalankan sebagai root); izin untuk
    # web server dipasang sesudahnya oleh apply_release_modes.
    tar -xzf "$package" -C "$failed_dir" --no-same-owner --no-same-permissions
    mv -T -- "$failed_dir" "$release"
    failed_dir="$release"

    # Penanda rilis (D.4a): di akar rilis, BUKAN di public/ (tidak pernah dilayani web server), izin 640 (umask 027 pada
    # subshell: 666 dikurangi 027; tanpa chmod). Ditulis sesudah ekstrak supaya apa pun di paket tertimpa; apply_release_modes
    # tidak menyentuhnya (hanya public/ dan rantai folder).
    # `rm -f` lebih dulu: berkas (atau tautan simbolik!) bernama sama dari paket tidak boleh mempertahankan izinnya atau
    # membuat penulisan melewati tautan ke tempat lain.
    rm -f -- "$release/$RELEASE_MARKER_FILE"
    (
        umask 027
        printf '%s\n' "$RELEASE_MARKER" >"$release/$RELEASE_MARKER_FILE"
    )

    # .env dan storage selalu dari shared/; paket tidak pernah membawanya (ln gagal bila sudah ada .env).
    ln -s -- "$shared/.env" "$release/.env"
    rm -rf -- "$release/storage"
    ln -s -- "$shared/storage" "$release/storage"
    mkdir -p -- "$release/bootstrap/cache"

    cd -- "$release"

    info "deploy:preflight"
    "$PHP_BIN" artisan deploy:preflight --expect-env="$EXPECT_ENV" --expect-url="$APP_URL"

    info "optimize"
    "$PHP_BIN" artisan optimize

    backup_database "$id"

    info "migrate --force"
    "$PHP_BIN" artisan migrate --force

    info "storage:link"
    "$PHP_BIN" artisan storage:link

    # Terakhir, sesudah semua perintah artisan menulis ke rilis: izin yang dibaca web server (lihat apply_release_modes).
    info "izin rantai dan public/"
    apply_release_modes "$id"

    failed_dir=""
    info "rilis $id siap diaktifkan"
}

# ---------------------------------------------------------------- activate

cmd_activate() {
    local id=${1:-}
    require_release_id "$id"
    require_deploy_path
    init_layout

    [[ -d $releases/$id && ! -L $releases/$id ]] || die "rilis $id belum disiapkan"

    # Salah tautan = gagal SEBELUM current diganti.
    require_docroot_link

    # Rilis yang akan aktif harus dapat dibaca web server; idempoten (prepare sudah memasangnya) dan gagal = current tetap.
    apply_release_modes "$id"

    local previous
    previous=$(current_release_id)

    # Catat rilis lama SEBELUM menukar: bila penukaran gagal, penanda hanya menunjuk rilis yang masih aktif.
    if [[ -n $previous && $previous != "$id" ]]; then
        printf '%s\n' "$previous" >"$shared/previous_release.tmp"
        mv -f -- "$shared/previous_release.tmp" "$shared/previous_release"
    fi

    swap_current "$id"
    info "rilis $id aktif"
}

# ---------------------------------------------------------------- rollback

cmd_rollback() {
    require_deploy_path
    init_layout

    [[ -f $shared/previous_release ]] || die "tidak ada rilis sebelumnya untuk rollback"

    local previous active
    previous=$(tr -d '\r\n' <"$shared/previous_release")
    require_release_id "$previous"
    [[ -d $releases/$previous && ! -L $releases/$previous ]] || die "rilis sebelumnya ($previous) sudah tidak ada"

    active=$(current_release_id)
    [[ $active != "$previous" ]] || die "rilis sebelumnya sama dengan yang aktif"

    # Rilis buatan sebelum perbaikan izin (G-359) lahir 750/640 dan web server menjawab 404 untuk semuanya: pasang izinnya
    # sebelum menukar. Gagal = current tetap dan previous_release tidak dihapus.
    apply_release_modes "$previous"

    swap_current "$previous"
    rm -f -- "$shared/previous_release"
    info "rollback ke rilis $previous (hanya kode; skema basis data tidak mundur)"
}

# ---------------------------------------------------------------- cleanup

cmd_cleanup() {
    require_deploy_path
    init_layout

    shopt -s nullglob
    rm -f -- "$incoming"/release-*.tar.gz "$incoming"/release-*.tar.gz.sha256
    rm -rf -- "$releases"/*.tmp
    shopt -u nullglob

    [[ -d $releases ]] || return 0

    local active="" previous=""
    active=$(current_release_id)
    if [[ -f $shared/previous_release ]]; then
        previous=$(tr -d '\r\n' <"$shared/previous_release")
    fi

    local -a ids=()
    local entry name
    shopt -s nullglob
    for entry in "$releases"/*/; do
        name=${entry%/}
        name=${name##*/}
        if [[ $name =~ $RELEASE_ID_PATTERN ]]; then
            ids+=("$name")
        fi
    done
    shopt -u nullglob

    local excess=$((${#ids[@]} - KEEP_RELEASES)) i
    for ((i = 0; i < excess; i++)); do
        name=${ids[i]}
        if [[ $name == "$active" || $name == "$previous" ]]; then
            continue
        fi
        rm -rf -- "${releases:?}/$name"
        info "rilis lama dibuang: $name"
    done
}

# ---------------------------------------------------------------- titik masuk

main() {
    local command=${1:-}
    case $command in
        prepare) cmd_prepare "${2:-}" ;;
        activate) cmd_activate "${2:-}" ;;
        rollback) cmd_rollback ;;
        cleanup) cmd_cleanup ;;
        *) die "pemakaian: remote.sh <prepare|activate|rollback|cleanup> [id-rilis]" ;;
    esac
}

main "$@"
