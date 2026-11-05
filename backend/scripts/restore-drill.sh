#!/usr/bin/env bash
#
# Backup-restore drill (M7, PRD §11: "a restore is tested before launch"). Lesson 26.
#
# 1. Backs up SOURCE with pg_dump (the same tool a nightly backup would use).
# 2. Restores it into a brand-new, empty database on TARGET_SERVER.
# 3. Proves the copy is complete: every table has the same number of rows AND the
#    same fingerprint (an md5 of all its rows), and the app's migrations all show as run.
#
# Usage:
#   SOURCE_URL='postgresql://user:pass@host:5432/dbname' \
#   TARGET_SERVER='postgresql://user:pass@localhost:5433' \
#   backend/scripts/restore-drill.sh
#
# SOURCE_URL can be staging's Neon database, or a Neon restore branch (see
# docs/runbooks/backup-restore.md). TARGET_SERVER is a Postgres server you control
# (your local one from compose.yaml); the drill creates and then drops its own database there.
# Needs pg_dump, pg_restore and psql at least as new as the source server (Neon runs 17:
# `docker run --rm postgres:17 pg_dump --version`).
#
# Never point TARGET_SERVER at a server real people use. The dump holds client data:
# it's written to a private temporary folder and deleted at the end, even on failure.

set -euo pipefail

: "${SOURCE_URL:?Set SOURCE_URL to the database to back up}"
: "${TARGET_SERVER:?Set TARGET_SERVER to a scratch Postgres server (no database name)}"

DRILL_DB="restore_drill_$(date +%Y%m%d_%H%M%S)"
TARGET_URL="${TARGET_SERVER%/}/${DRILL_DB}"
WORK="$(mktemp -d)"
chmod 700 "$WORK"
DUMP="$WORK/backup.dump"

cleanup() {
  rm -rf "$WORK"
  psql "${TARGET_SERVER%/}/postgres" -q -c "DROP DATABASE IF EXISTS \"$DRILL_DB\"" >/dev/null 2>&1 || true
}
trap cleanup EXIT

step() { printf '\n== %s\n' "$1"; }
started=$(date +%s)

step "1/4 Backing up the source (pg_dump, custom format)"
pg_dump --format=custom --no-owner --no-privileges --file="$DUMP" "$SOURCE_URL"
printf 'Backup size: %s\n' "$(du -h "$DUMP" | cut -f1)"

step "2/4 Restoring into a new database: $DRILL_DB"
psql "${TARGET_SERVER%/}/postgres" -q -c "CREATE DATABASE \"$DRILL_DB\""
pg_restore --no-owner --no-privileges --exit-on-error --dbname="$TARGET_URL" "$DUMP"

step "3/4 Comparing every table (row count + fingerprint of all rows)"
# For each table: "name|rows|md5 of every row in primary-key order". Same output on both sides = same data.
FINGERPRINT_SQL=$(cat <<'SQL'
DO $$
DECLARE t record; n bigint; h text; ord text;
BEGIN
  CREATE TEMP TABLE drill_result(name text, rows bigint, fingerprint text);
  FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename LOOP
    SELECT coalesce(string_agg(quote_ident(a.attname), ', ' ORDER BY a.attnum), '1') INTO ord
      FROM pg_index i JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)
      WHERE i.indrelid = t.tablename::regclass AND i.indisprimary;
    EXECUTE format('SELECT count(*), md5(coalesce(string_agg(x::text, ''|'' ORDER BY %s), '''')) FROM %I x', ord, t.tablename) INTO n, h;
    INSERT INTO drill_result VALUES (t.tablename, n, h);
  END LOOP;
END $$;
SELECT name || '|' || rows || '|' || fingerprint FROM drill_result ORDER BY name;
SQL
)
psql "$SOURCE_URL" -At -c "$FINGERPRINT_SQL" > "$WORK/source.txt"
psql "$TARGET_URL" -At -c "$FINGERPRINT_SQL" > "$WORK/restored.txt"

if ! diff -u "$WORK/source.txt" "$WORK/restored.txt"; then
  echo "FAILED: the restored copy differs from the source (lines above)." >&2
  exit 1
fi
tables=$(wc -l < "$WORK/source.txt")
rows=$(awk -F'|' '{ s += $2 } END { print s }' "$WORK/source.txt")
printf 'All %s tables match: %s rows, identical fingerprints.\n' "$tables" "$rows"

step "4/4 Checking the app sees a complete database"
pending=$(psql "$TARGET_URL" -At -c "SELECT count(*) FROM migrations")
printf 'Migrations recorded in the copy: %s\n' "$pending"
for table in firms users matters contacts deadlines documents document_versions audit_logs; do
  printf '  %-18s %s rows\n' "$table" "$(psql "$TARGET_URL" -At -c "SELECT count(*) FROM $table")"
done

printf '\nRESTORE DRILL PASSED in %ss. (Temporary database and backup file are deleted now.)\n' "$(( $(date +%s) - started ))"
