#!/bin/sh
# Dumps the site's database into the db-dumps volume, which a Coolify volume
# backup then copies to S3. A dump restores into any MariaDB, where a copy of
# the running server's data directory may not.
#
# Runs as a Coolify scheduled task in the web container: site-db-backup
# Keeps the newest DB_DUMP_KEEP dumps (default 3).
set -eu

dir="${DB_DUMP_DIR:-/app/backups}"
keep="${DB_DUMP_KEEP:-3}"
log() { echo "site-db-backup: $*"; }

[ -w "$dir" ] || { log "$dir is not writable"; exit 1; }

name="db-$(date -u +%Y%m%dT%H%M%SZ).sql"
# Written under a temporary name, so that a volume backup running at the same
# time never picks up half a dump.
tmp="$dir/.$name.partial"
trap 'rm -f "$tmp" "$tmp.gz"' EXIT

cd /app
# Cache tables keep their structure and lose their rows.
/app/vendor/bin/drush --root=/app/web sql:dump \
  --structure-tables-list='cache,cache_*' \
  --extra-dump=--single-transaction \
  --gzip --result-file="$tmp" >/dev/null

gzip -t "$tmp.gz"
mv "$tmp.gz" "$dir/$name.gz"
log "wrote $dir/$name.gz ($(du -h "$dir/$name.gz" | cut -f1))"

# shellcheck disable=SC2012  # the names are ours and hold no odd characters
ls -1t "$dir"/db-*.sql.gz | tail -n +"$((keep + 1))" | while read -r old; do
  rm -f "$old"
  log "removed $old"
done
