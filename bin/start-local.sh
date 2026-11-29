#!/usr/bin/env bash
set -euo pipefail
APP_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_FLAGS=()
if ! php -r 'exit(in_array("mysql",PDO::getAvailableDrivers(),true)?0:1);'; then
  PHP_FLAGS=(-d extension=pdo_mysql)
fi
php "${PHP_FLAGS[@]}" "$APP_DIR/bin/check-db.php"
mkdir -p "$APP_DIR/var/sessions"
chmod 700 "$APP_DIR/var/sessions"
echo 'Apri http://127.0.0.1:8080 — Ctrl+C per fermare il server.'
exec php "${PHP_FLAGS[@]}" -d opcache.enable_cli=0 -d "session.save_path=$APP_DIR/var/sessions" -S 127.0.0.1:8080 -t "$APP_DIR/public"
