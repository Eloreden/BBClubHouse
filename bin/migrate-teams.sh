#!/usr/bin/env bash
set -euo pipefail
APP_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
DB_NAME="$(php -r '$c=require $argv[1]; if(!preg_match("/(?:^|;)dbname=([a-zA-Z0-9_]+)(?:;|$)/",$c["dsn"],$m))exit(1);echo $m[1];' "$APP_DIR/config.php")"
BACKUP_DIR="$APP_DIR/var/backups"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
umask 077
sudo mariadb-dump --single-transaction "$DB_NAME" > "$BACKUP_DIR/before-team-management-$(date +%Y%m%d-%H%M%S).sql"
sudo mariadb "$DB_NAME" < "$APP_DIR/database/migrations/002-team-management.sql"
echo 'Backup completato e tabelle della gestione squadra create. Ricarica il sito.'
