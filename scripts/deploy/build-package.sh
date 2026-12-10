#!/usr/bin/env bash
# Pembuat dan pemeriksa paket rilis (jalur D, checkpoint D.3, ADR-0015, ROADMAP G-357).
#
#   build-package.sh build <id-rilis> <folder-keluaran> [folder-sumber]
#       Membuat <folder-keluaran>/release-<id>.tar.gz + .sha256 + salinan remote.sh, LALU memeriksanya
#       (verify). Folder sumber bawaan = akar repo. Isi paket = DAFTAR IZIN (bukan daftar larangan):
#       yang tidak disebut di sini tidak pernah ikut, sehingga berkas baru yang lupa dikecualikan
#       (.env, tests/, node_modules/, storage/, cache bootstrap) tidak dapat bocor ke server.
#   build-package.sh verify <paket.tar.gz>
#       Memeriksa isi paket: hanya entri daftar izin, berkas wajib ada, tidak ada .env*, .git, public/hot,
#       public/storage, RELEASE_MARKER (penanda rilis; hanya dibuat di server), atau bootstrap/cache selain
#       .gitignore. Gagal = exit 1.
#
# Tidak membaca atau menulis rahasia apa pun; dijalankan di runner Actions (repo publik) dan di test.
set -euo pipefail
export LC_ALL=C

readonly RELEASE_ID_PATTERN='^[0-9]{14}-[0-9a-f]{12}$'

# Entri tingkat atas yang diizinkan; bootstrap/ dibatasi lebih lanjut (tiga berkas saja).
readonly -a TOP_LEVEL=(app bootstrap config database lang public resources routes vendor artisan composer.json composer.lock)
readonly -a BOOTSTRAP_FILES=(bootstrap/app.php bootstrap/providers.php bootstrap/cache/.gitignore)
# public/build/manifest.json: hasil build frontend; tanpa ini halaman tidak dapat dirender, dan pemeriksaan
# kesehatan deploy (/build/manifest.json) memastikan berkas ini sampai ke server dan dilayani publik.
readonly -a REQUIRED_FILES=(artisan composer.json composer.lock public/index.php public/build/manifest.json bootstrap/app.php bootstrap/providers.php bootstrap/cache/.gitignore vendor/autoload.php)

die() {
    echo "GAGAL: $*" >&2
    exit 1
}

script_dir() {
    cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd
}

# Periksa isi paket; mengembalikan 1 (tanpa keluar) bila ada pelanggaran supaya `build` dapat membuang paketnya.
verify_package() {
    local package=${1:-}
    [[ -f $package ]] || {
        echo "paket tidak ditemukan" >&2
        return 1
    }

    local -a entries=()
    mapfile -t entries < <(tar -tzf "$package")
    if ((${#entries[@]} == 0)); then
        echo "paket kosong" >&2
        return 1
    fi

    local entry path top
    local -A present=()
    local errors=0

    for entry in "${entries[@]}"; do
        path=${entry#./}
        path=${path%/}
        [[ -n $path ]] || continue
        present[$path]=1
        top=${path%%/*}

        # .env* di luar vendor (dependensi) dan komponen ".git" di mana pun.
        if [[ $top != vendor && $path =~ (^|/)\.env([.][^/]*)?$ ]]; then
            echo "berkas lingkungan tidak boleh ikut paket: $path" >&2
            errors=$((errors + 1))
        fi
        if [[ $path =~ (^|/)\.git(/|$) ]]; then
            echo "komponen .git tidak boleh ikut paket: $path" >&2
            errors=$((errors + 1))
        fi
        # Penanda rilis (D.4a) lahir hanya di server (remote.sh prepare): paket yang membawanya, di mana pun letaknya
        # (termasuk di bawah public/, yang dilayani web server), ditolak.
        if [[ $path =~ (^|/)RELEASE_MARKER$ ]]; then
            echo "penanda rilis tidak boleh ikut paket: $path" >&2
            errors=$((errors + 1))
        fi

        if [[ ! " ${TOP_LEVEL[*]} " == *" $top "* ]]; then
            echo "tidak diizinkan di tingkat atas: $top" >&2
            errors=$((errors + 1))
            continue
        fi

        case $path in
            bootstrap | bootstrap/cache) ;;
            bootstrap/*)
                if [[ ! " ${BOOTSTRAP_FILES[*]} " == *" $path "* ]]; then
                    echo "bootstrap hanya boleh memuat app.php, providers.php, cache/.gitignore: $path" >&2
                    errors=$((errors + 1))
                fi
                ;;
            public/hot | public/storage | public/storage/*)
                echo "tidak boleh ikut paket: $path" >&2
                errors=$((errors + 1))
                ;;
        esac
    done

    local required
    for required in "${REQUIRED_FILES[@]}"; do
        if [[ -z ${present[$required]:-} ]]; then
            echo "berkas wajib tidak ada di paket: $required" >&2
            errors=$((errors + 1))
        fi
    done

    if ((errors > 0)); then
        echo "GAGAL: isi paket tidak sah ($errors pelanggaran)" >&2
        return 1
    fi

    echo "paket sah (${#entries[@]} entri)"
}

cmd_verify() {
    verify_package "${1:-}" || exit 1
}

cmd_build() {
    local id=${1:-} output=${2:-} source=${3:-}
    [[ $id =~ $RELEASE_ID_PATTERN ]] || die "id rilis tidak sah (bentuk: YYYYmmddHHMMSS-sha12)"
    [[ -n $output ]] || die "folder keluaran wajib"

    local here
    here=$(script_dir)
    if [[ -z $source ]]; then
        source=$(cd -- "$here/../.." && pwd)
    fi
    [[ -d $source ]] || die "folder sumber tidak ada"

    local item
    for item in "${TOP_LEVEL[@]}"; do
        [[ -e $source/$item ]] || die "sumber tidak lengkap, tidak ada: $item"
    done
    for item in "${BOOTSTRAP_FILES[@]}"; do
        [[ -e $source/$item ]] || die "sumber tidak lengkap, tidak ada: $item"
    done

    mkdir -p -- "$output"
    local package="$output/release-$id.tar.gz"
    [[ ! -e $package ]] || die "paket untuk id ini sudah ada"

    # bootstrap/ DISEBUT BERKAS PER BERKAS (bukan foldernya): cache hasil build tidak ikut.
    tar -czf "$package" -C "$source" \
        --owner=0 --group=0 --numeric-owner \
        --anchored --exclude='public/hot' --exclude='public/storage' \
        app config database lang public resources routes vendor \
        artisan composer.json composer.lock \
        "${BOOTSTRAP_FILES[@]}"

    (cd -- "$output" && sha256sum "release-$id.tar.gz" >"release-$id.tar.gz.sha256")

    # remote.sh dikirim bersama paket: server selalu menjalankan skrip dari commit yang sama.
    cp -- "$here/remote.sh" "$output/remote.sh"

    # Paket yang tidak lolos tidak boleh tertinggal di folder keluaran (langkah unggah dapat mengambilnya).
    if ! verify_package "$package"; then
        rm -f -- "$package" "$package.sha256" "$output/remote.sh"
        die "paket yang dibuat tidak lolos verifikasi dan dibuang"
    fi
}

main() {
    local command=${1:-}
    case $command in
        build) cmd_build "${2:-}" "${3:-}" "${4:-}" ;;
        verify) cmd_verify "${2:-}" ;;
        *) die "pemakaian: build-package.sh build <id-rilis> <folder-keluaran> [folder-sumber] | verify <paket.tar.gz>" ;;
    esac
}

main "$@"
