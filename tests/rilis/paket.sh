#!/usr/bin/env bash
# Membuat paket web siap pasang: kode, pustaka PHP, dan berkas tampilan. Tidak perlu Composer atau Node di server.
# Pakai: tests/rilis/paket.sh 1.0.0-beta.1 folder-hasil
set -euo pipefail
versi=$1; hasil=$(mkdir -p "$2" && cd "$2" && pwd)
akar=$(cd "$(dirname "$0")/../.." && pwd)
kerja=$(mktemp -d); p="$kerja/erp-vibetool"; mkdir "$p"
git -C "$akar" archive HEAD | tar -x -C "$p"
cd "$p"
rm -rf android ios tests .github docs/gambar docs/riset docs/rilis README.md CLAUDE.md AGENTS.md phpunit.xml package.json package-lock.json vite.config.js .npmrc .editorconfig .gitattributes .gitignore
cp "$akar/docs/rilis/PASANG.md" BACA-DULU.md
sed -i -E 's#\]\(\.\./(android|ios)/README\.md\)#](https://github.com/dirazerita/Software-ERP-Vibetool/blob/claude/software-erp-3micow/\1/README.md)#g' docs/*.md
printf '%s\n%s\n' "$versi" "$(git -C "$akar" rev-parse HEAD)" > VERSI
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-progress --quiet
rm -f bootstrap/cache/config.php bootstrap/cache/routes*.php storage/logs/*.log

# Yang tidak boleh ikut keluar.
salah=$(find . -path ./vendor -prune -o \( -name '.env' -o -name '*.sqlite*' -o -name '*.log' -o -name '*.jks' -o -name '*.p12' -o -name '*.pem' -o -name '*.key' -o -name 'auth.json' \) -print)
salah+=$(grep -rlE --exclude-dir=vendor -e '-----BEGIN [A-Z ]*PRIVATE KEY-----[A-Za-z0-9+/]|sk-ant-[a-z0-9]{6}|gh[pousr]_[A-Za-z0-9]{30}|AKIA[0-9A-Z]{16}' . || true)
salah+=$(grep -rlF -- "$kerja" . || true)
salah+=$(grep -E '^(APP_KEY|DB_PASSWORD)=.+' .env.example || true)
[ -z "$salah" ] || { echo "Berkas yang tidak boleh ikut: $salah"; exit 1; }
[ -f LICENSE ] && [ -f lisensi/Plus-Jakarta-Sans-OFL.txt ] && [ -d vendor/filament ] && [ -d public/js/filament ] && [ -f public/build/manifest.json ] && [ -f public/.htaccess ] && [ -f .env.example ]
[ ! -d vendor/phpunit ]

cd "$kerja"
rm -f "$hasil/erp-vibetool-web-$versi.zip"
zip -qr -9 "$hasil/erp-vibetool-web-$versi.zip" erp-vibetool
ls -la "$hasil"
rm -rf -- "${kerja:?}/erp-vibetool"
