---
title: Back up database dumps, not the database volume
status: accepted
date: 2026-12-13
decision-makers: [hussainweb]
---

# Back up database dumps, not the database volume

## Context

Coolify backs up Docker volumes to S3 on a schedule. Its first backups of the site included the `mariadb-data` volume, which is a copy of a running server's data directory. One did restore in testing, but only after InnoDB recovered it from its crash log, and nothing guarantees the next one will.

## Decision

- A scheduled Coolify task runs `site-db-backup` in the `web` container every night. It writes a gzipped `drush sql:dump` to the `db-dumps` volume, leaving out cache table rows, and keeps the newest three.
- Coolify backs up two volumes to S3, an hour after the dump: `db-dumps` and `drupal-files`.
- `mariadb-data` is not backed up.

## Consequences

- Each backup holds a consistent dump that `ddev import-db` or `drush sql:cli` loads directly. Restoring both archives into DDEV was tested on 2026-12-13.
- A backup is only as fresh as the last dump, so the dump has to finish before the volume backup starts.
- The steps to restore are in [hosting](../hosting.md#restoring-a-backup).
