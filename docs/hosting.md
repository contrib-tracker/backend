---
description: How production runs on Coolify, how it is backed up and how to restore it.
weight: 40
---

# Hosting on Coolify

Production runs on a self-hosted [Coolify](https://coolify.io/) 4.7; `contrib.axelerant.com` moved there from Upsun (Platform.sh) on 2026-12-11. CI no longer deploys to Upsun, and the Upsun project stays up for a few days as a fallback before it and its configuration are removed.

## How it fits together

- **Image.** CI builds the `Dockerfile` on every run and, on `main`, pushes it to `ghcr.io/contrib-tracker/backend` as `latest` and `sha-<commit>`. It is based on [`hussainweb/drupal-base`](https://github.com/hussainweb/docker-drupal-base) (FrankenPHP), runs `composer install --no-dev` and installs the ct theme's runtime dependencies. `docker/Caddyfile` is the base image's Caddyfile with a few project rules added; keep the rest of it in step with the base image.
- **Stack.** `docker-compose.yml` runs the image as `web`, with MariaDB 12.3 (`mariadb`) and Valkey 8 as the Redis cache (`valkey`). Coolify deploys it as a Docker Compose resource.
- **Deploy.** After the tests pass on `main`, the `deploy_coolify` job calls Coolify's deploy webhook through the `production` GitHub environment. Coolify pulls the new `latest` and replaces the containers.
- **Settings.** `settings.container.php` reads everything from environment variables when `DRUPAL_ENVIRONMENT` is set. `.env.example` lists every variable.

## Setting up the Coolify resource

Do these once, in Coolify, on the server that will run the site.

1. **Resource.** New resource → Docker Compose, from this repository, branch `main`, compose file `/docker-compose.yml`. Turn **off** automatic deployment on push: CI deploys after the tests, and Coolify's own webhook would deploy untested code a second time.
2. **Image access.** The repository is public, so the package should be too. Check that after the first push from `main` (the package's settings on GitHub). If it is private, add a GHCR login with a `read:packages` token under the server's **Registries** tab and run its check.
3. **Variables.** Set them in the resource's environment variables; `.env.example` explains each.
   - `HASH_SALT`: a new random value. Sessions and one-time login links from Upsun stop working at cutover, so everyone signs in again.
   - `DB_PASSWORD`, `DB_ROOT_PASSWORD`: new random values.
   - `TRUSTED_HOST_PATTERNS`: for example `^contrib\.axelerant\.com$`, plus the Coolify test domain while it is in use. The health check sends the domain as its `Host`, so a pattern that does not match it keeps the container unhealthy.
   - `DRUSH_OPTIONS_URI`, `SENTRY_DSN`, `SLACK_WEBHOOK_URL`: from the Upsun environment's variables.
   - `GITHUB_AUTH_TOKEN`: the GitHub token Upsun sets as `ct_github.settings`' `github_auth_token`. Without it no code contributions are fetched.
   - `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`: the Google OAuth client Upsun sets on `social_auth_google.settings`. Without them nobody can log in with Google. The client's authorised redirect URIs must include `https://<domain>/user/login/google/callback` for the Coolify domain.
   - Any other `drupalconfig:` or `drupalsettings:` variable on Upsun needs an equivalent before cutover; `settings.container.php` maps only the ones above.
4. **Domain.** Give the `web` service its domain, on port 80. Without a domain Coolify writes no proxy labels and the site answers `503 no available server`.
5. **Post-deployment command.** None. The image's entrypoint runs `drush deploy` on every container start, before the web server, so a container whose update fails never becomes healthy and Coolify keeps the previous one. On an empty database it does nothing; import a database, then run `site-deploy` in the `web` container. Set `AUTO_DEPLOY=false` to start a container without updating the site.
6. **Cron.** A scheduled task running `drush core:cron` in the `web` container every 20 minutes (`*/20 * * * *`). This drives contribution tracking: without it new contributions silently stop arriving. Add it only to the production resource, so that other copies do not query drupal.org and GitHub.
7. **Backups.** Two volume backups to S3, with retention, and one scheduled task that feeds the second:
   - `drupal-files`: the uploaded files.
   - `db-dumps`: database dumps. A scheduled task running `site-db-backup` in the `web` container writes a gzipped `drush sql:dump` there and keeps the newest three. Schedule it an hour before the volume backup, with explicit cron times on both, so that the newest dump is always in the copy that goes to S3.

   Do not back up `mariadb-data` in its place: a copy of a running server's data directory may not restore. `drupal-private` holds only caches.
8. **Deploy secrets.** On the GitHub `production` environment, set `COOLIFY_WEBHOOK_URL` (the resource's Webhooks tab) and `COOLIFY_API_TOKEN` (Keys & Tokens, with the `deploy` permission). The `deploy_coolify` job fails until both are set.

## Restoring a backup

Coolify stores each volume backup in the S3 bucket as `volume-<resource id>-<volume>-<timestamp>.tar.gz`, one folder per backup job. The `db-dumps` archive holds the newest three `db-<time>.sql.gz` dumps at its top level; the `drupal-files` archive holds the contents of `web/sites/default/files`. The steps below were last run against production's backups on 2026-12-13.

1. Download the newest `db-dumps` and `drupal-files` archives from the bucket and unpack each into its own empty directory.
2. Load the newest dump.
   - Into DDEV: `ddev import-db --file=<dir>/db-<time>.sql.gz`.
   - Into a Coolify stack: copy the dump into the `web` container and run `gzip -dc db-<time>.sql.gz | drush sql:cli`.
3. Copy the unpacked files into `web/sites/default/files` (the `drupal-files` volume on Coolify), replacing what is there.
4. Run `ddev drush deploy` locally, or `site-deploy` in the `web` container. It applies any updates that are newer than the backup.
5. Check that the front page and `/user/login` answer, and that `drush config:status` shows no differences.

A restored copy holds real user data. Delete it when you are done, and go back to the limited set with `resticprofile ddev.restore latest`.

## Rolling back

Set `IMAGE_TAG` to `sha-<short commit>` of a previous build and redeploy; nothing is rebuilt. CI keeps the last five builds. Set it back to `latest` afterwards, or later deploys keep running the old image.

## Running the stack locally

DDEV remains the development environment. To try the production image itself, copy `.env.example` to an env file outside the repository, fill in the blanks, and run `docker compose --env-file <file> up -d`. The compose file publishes no ports, so test from inside the container, for example `docker compose exec web curl -H 'Host: localhost' http://127.0.0.1/`. Do not leave a `.env` in the project root: `load.environment.php` reads it into PHP under DDEV too.
