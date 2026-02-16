#!/bin/bash
# ============================================================
# ゲストハウスマル正 - データベース自動バックアップスクリプト
# 
# 使用方法:
#   chmod +x scripts/backup_database.sh
#   ./scripts/backup_database.sh
#
# cron設定例（毎日午前3時に実行）:
#   0 3 * * * /path/to/marusho/scripts/backup_database.sh
# ============================================================

# --- 設定（※ 環境に合わせて変更してください） ---
DB_HOST="127.0.0.1"
DB_USER="your_db_user"
DB_PASS="your_db_password"
DB_NAME="guesthouse_marusho"
DB_PORT="3306"

# バックアップ先ディレクトリ（スクリプトの場所を基準に設定）
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
BACKUP_DIR="${SCRIPT_DIR}/../db_backups"

# 保持するバックアップファイル数（古いものから自動削除）
MAX_BACKUPS=30

# --- 実行 ---
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
BACKUP_FILE="${BACKUP_DIR}/backup_${TIMESTAMP}.sql"

# バックアップディレクトリの作成
mkdir -p "${BACKUP_DIR}"

# mysqldumpの実行
echo "[$(date)] バックアップ開始: ${DB_NAME}"

mysqldump \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USER}" \
    --password="${DB_PASS}" \
    --single-transaction \
    --routines \
    --triggers \
    --add-drop-table \
    "${DB_NAME}" > "${BACKUP_FILE}" 2>/dev/null

# 結果チェック
if [ $? -eq 0 ] && [ -s "${BACKUP_FILE}" ]; then
    # gzip圧縮
    gzip "${BACKUP_FILE}"
    COMPRESSED_FILE="${BACKUP_FILE}.gz"
    FILE_SIZE=$(du -h "${COMPRESSED_FILE}" | cut -f1)
    echo "[$(date)] バックアップ成功: ${COMPRESSED_FILE} (${FILE_SIZE})"
else
    echo "[$(date)] バックアップ失敗!" >&2
    rm -f "${BACKUP_FILE}"
    exit 1
fi

# 古いバックアップの削除（MAX_BACKUPSを超えた分）
BACKUP_COUNT=$(ls -1 "${BACKUP_DIR}"/backup_*.sql.gz 2>/dev/null | wc -l)
if [ "${BACKUP_COUNT}" -gt "${MAX_BACKUPS}" ]; then
    DELETE_COUNT=$((BACKUP_COUNT - MAX_BACKUPS))
    ls -1t "${BACKUP_DIR}"/backup_*.sql.gz | tail -n "${DELETE_COUNT}" | xargs rm -f
    echo "[$(date)] 古いバックアップを${DELETE_COUNT}件削除"
fi

echo "[$(date)] バックアップ完了"
