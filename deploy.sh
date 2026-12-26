#!/bin/bash
# Memperbarui situs di shared hosting dari branch "deploy" yang dirakit GitHub (.github/workflows/tests.yml).
# Dijalankan di Terminal cPanel, dari folder aplikasi: bash deploy.sh
# .env, basis data, dan berkas unggahan tidak ikut di branch itu, jadi tidak tersentuh.

# Di dalam fungsi, supaya bash sudah membaca semuanya sebelum berkas ini ikut diganti
perbarui() {
    set -e
    git fetch --depth 1 origin deploy

    # Berkas yang diubah langsung di server (misalnya .htaccess oleh cPanel) akan hilang bila ditimpa
    if ! git diff --quiet; then
        echo "BERHENTI: berkas ini diubah langsung di server. Situs belum diperbarui."
        git diff --stat
        exit 1
    fi

    git reset --hard --quiet FETCH_HEAD
    # Cache versi lama bisa menyebut kelas yang sudah tidak ada
    rm -f bootstrap/cache/*.php
    php artisan optimize:clear
    php artisan migrate --force
    php artisan optimize
    echo "SELESAI: $(git log -1 --format=%s)"
    exit
}
perbarui
