#!/bin/sh
# Updates an installed site from the image: drush deploy (updatedb,
# config:import, cache:rebuild, deploy hooks).
#
# It never installs. On an empty database it says so and leaves the site for
# a database to be imported; run it again after the import.
#
# Runs from the entrypoint on every container start (AUTO_DEPLOY=true), and
# by hand: docker exec <container> site-deploy
set -eu

cd /app
drush() { /app/vendor/bin/drush --root=/app/web "$@"; }
log() { echo "site-deploy: $*"; }

wait="${DB_WAIT_SECONDS:-120}"
log "waiting up to ${wait}s for the database at ${DB_HOST:-mariadb}:${DB_PORT:-3306}"
i=0
# shellcheck disable=SC2016  # PHP code, not shell
until php -r '
  $h = getenv("DB_HOST") ?: "mariadb"; $p = (int) (getenv("DB_PORT") ?: 3306);
  try { new PDO("mysql:host=$h;port=$p", getenv("DB_USER") ?: "drupal", getenv("DB_PASSWORD")); exit(0); }
  catch (Throwable $e) { exit(1); }' 2>/dev/null; do
  i=$((i + 2))
  [ "$i" -lt "$wait" ] || { log "database not reachable"; exit 1; }
  sleep 2
done

if [ "$(drush status --field=bootstrap 2>/dev/null)" != "Successful" ]; then
  log "no installed site in the database: nothing to update. Import a database, then run site-deploy."
  exit 0
fi

log "site installed: drush deploy"
drush deploy -y

changes="$(drush config:status --format=list 2>/dev/null || true)"
if [ -n "$changes" ]; then
  log "WARNING: active config differs from config/sync:"
  echo "$changes"
fi

log "done"
