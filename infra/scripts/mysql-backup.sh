#!/usr/bin/env bash
# Consistent logical backup of one MySQL database, with the binlog coordinates needed for
# point-in-time recovery written into the dump header (--source-data=2).
#
# Production relies on the managed database's daily snapshots (kept 30 days) and PITR (7 days),
# D-043. This script is for self-hosted environments, ad-hoc copies before risky migrations, and
# the restore drill.
#
#   infra/scripts/mysql-backup.sh <database> <output-dir>
# Connection options come from MYSQL_OPTS (e.g. "-h 127.0.0.1 -u backup -p...") or ~/.my.cnf.
set -euo pipefail

db="${1:?database name}"
out_dir="${2:?output directory}"
mkdir -p "$out_dir"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
file="$out_dir/${db}-${stamp}.sql.gz"

# shellcheck disable=SC2086
mysqldump ${MYSQL_OPTS:-} --single-transaction --source-data=2 --routines --triggers --events \
  --hex-blob --set-gtid-purged=AUTO --databases "$db" | gzip -9 > "$file"

sha256sum "$file" > "$file.sha256"
echo "$file"
