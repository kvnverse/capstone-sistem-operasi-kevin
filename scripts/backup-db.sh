#!/bin/bash
# backup-db.sh - backup harian db_kevin16178 (Capstone Sistem Operasi Tahap 2)
# Dijadwalkan oleh /etc/cron.d/db-backup-kevin16178 (root, 02:00 harian)
set -euo pipefail
BACKUP_DIR="/home/kevin/backup"
CRED_FILE="/etc/mysql/capstone-backup.cnf"
STAMP="$(date +%Y%m%d_%H%M)"
OUT="$BACKUP_DIR/db_kevin16178_${STAMP}.sql"
mkdir -p "$BACKUP_DIR"
mysqldump --defaults-extra-file="$CRED_FILE" --single-transaction --routines --triggers db_kevin16178 > "$OUT"
chmod 640 "$OUT"
ln -sfn "$(basename "$OUT")" "$BACKUP_DIR/latest.sql"
# Retensi: simpan 14 berkas backup terbaru
ls -1t "$BACKUP_DIR"/db_kevin16178_*.sql | tail -n +15 | xargs -r rm -f --
echo "[$(date '+%F %T')] backup OK: $OUT ($(du -h "$OUT" | cut -f1))"
