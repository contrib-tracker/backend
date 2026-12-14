---
title: Use sanitized restic snapshots for local and CI data
status: accepted
date: 2026-10-23
decision-makers: [hussainweb]
---

# Use sanitized restic snapshots for local and CI data

## Context

Developers and CI need a realistic database and files to work against. Pulling production's copy straight from the host put real user data on every laptop and CI runner, and tied local setup to the hosting provider's CLI.

## Decision

Keep a limited, sanitized set of the database and files as restic snapshots in an S3 bucket, managed with [resticprofile](https://creativeprojects.github.io/resticprofile/) through `profiles.yaml`. `resticprofile ddev.restore latest` restores it into DDEV, and CI restores the same snapshots before running the tests. The bucket's keys come from 1Password, or from the `ASSETS_AWS_*` environment variables in CI.

## Consequences

- Local setup no longer depends on the host, so moving production to Coolify did not change it.
- Real user data stays in production and its backups.
- The snapshot has to be refreshed by hand when the schema moves on. A stale snapshot can break CI when an update hook expects something that is no longer in the code, as happened with the Drupal 11.5 update.
