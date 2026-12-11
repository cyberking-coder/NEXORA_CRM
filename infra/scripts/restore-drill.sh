#!/usr/bin/env bash
# Restore drill (D-043): proves a backup plus binary logs can bring a database back to a chosen
# moment just before an accident, and measures how long it takes.
#
#   1. create a drill database with 10,000 rows and take a full backup
#   2. write 500 more rows after the backup (only the binlog has them)
#   3. mark the recovery point, then run an accidental DELETE
#   4. restore the backup into a new database and replay the binlog up to the recovery point
#   5. verify row counts and table checksum match the state at the recovery point
#
# Run against a disposable MySQL server (local or staging), never production.
#   MYSQL_OPTS="-uroot" infra/scripts/restore-drill.sh
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
work="$(mktemp -d)"
src=nexora_drill
dst=nexora_drill_restored
q() { mysql ${MYSQL_OPTS:-} -N -B -e "SET SESSION cte_max_recursion_depth = 100000; $1"; }

started=$(date +%s)
q "DROP DATABASE IF EXISTS $src; DROP DATABASE IF EXISTS $dst; CREATE DATABASE $src;"
q "CREATE TABLE $src.contacts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, created_at DATETIME(6) NOT NULL, KEY (tenant_id));"
q "INSERT INTO $src.contacts (tenant_id, name, created_at)
   WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 10000)
   SELECT 1 + (i % 20), CONCAT('Contact ', i), UTC_TIMESTAMP(6) FROM n;" 

echo "1. Full backup"
backup=$(MYSQL_OPTS="${MYSQL_OPTS:-}" "$here/mysql-backup.sh" "$src" "$work")
coords=$(zcat "$backup" | grep -m1 -E "(SOURCE|MASTER)_LOG_FILE=" || true)
# MySQL 8.4 writes SOURCE_LOG_FILE/POS; 8.0 writes MASTER_LOG_FILE/POS.
start_file=$(sed -E "s/.*_LOG_FILE='([^']+)'.*/\1/" <<< "$coords")
start_pos=$(sed -E 's/.*_LOG_POS=([0-9]+).*/\1/' <<< "$coords")
echo "   $backup (binlog $start_file:$start_pos)"

echo "2. 500 writes after the backup"
q "INSERT INTO $src.contacts (tenant_id, name, created_at)
   WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 500)
   SELECT 1, CONCAT('Late contact ', i), UTC_TIMESTAMP(6) FROM n;"
q "FLUSH BINARY LOGS;"
expected_rows=$(q "SELECT COUNT(*) FROM $src.contacts")
expected_sum=$(q "CHECKSUM TABLE $src.contacts" | awk '{print $2}')
read -r stop_file stop_pos < <(q "SHOW BINARY LOGS" | tail -1 | awk '{print $1, 4}')
echo "   recovery point: $stop_file:$stop_pos, $expected_rows rows, checksum $expected_sum"

echo "3. Accident: DELETE FROM contacts WHERE tenant_id = 1"
q "DELETE FROM $src.contacts WHERE tenant_id = 1;"
echo "   rows now: $(q "SELECT COUNT(*) FROM $src.contacts")"

echo "4. Restore backup into $dst and replay binlog to the recovery point"
restore_started=$(date +%s)
binlog_dir=$(dirname "$(q "SELECT @@log_bin_basename")")
files=$(q "SHOW BINARY LOGS" | awk -v s="$start_file" -v e="$stop_file" '$1>=s && $1<e {print $1}')
# Same server, so with GTIDs on (MySQL 8.4, managed MySQL) the dump's GTID_PURGED is dropped and
# the binlog is replayed with --skip-gtids: those transactions are already executed here and
# would otherwise be skipped silently. A restore into a new instance keeps both.
zcat "$backup" | sed "s/\`$src\`/\`$dst\`/g" | sed '/GTID_PURGED/d' | mysql ${MYSQL_OPTS:-}
# shellcheck disable=SC2086
# --rewrite-db runs before --database, so the filter names the restored database.
(cd "$binlog_dir" && mysqlbinlog --skip-gtids --start-position="$start_pos" --rewrite-db="$src->$dst" --database="$dst" $files) | mysql ${MYSQL_OPTS:-}
restore_seconds=$(( $(date +%s) - restore_started ))

echo "5. Verify"
got_rows=$(q "SELECT COUNT(*) FROM $dst.contacts")
got_sum=$(q "CHECKSUM TABLE $dst.contacts" | awk '{print $2}')
echo "   restored rows $got_rows (expected $expected_rows), checksum $got_sum (expected $expected_sum)"

q "DROP DATABASE $src; DROP DATABASE $dst;"
rm -rf "$work"
total=$(( $(date +%s) - started ))
if [ "$got_rows" = "$expected_rows" ] && [ "$got_sum" = "$expected_sum" ]; then
  echo "PASS: restored to the recovery point in ${restore_seconds}s (drill total ${total}s)"
else
  echo "FAIL: restored data does not match the recovery point"
  exit 1
fi
