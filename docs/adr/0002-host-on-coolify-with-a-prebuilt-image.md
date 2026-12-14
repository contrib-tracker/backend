---
title: Host on Coolify with an image CI builds from drupal-base
status: accepted
date: 2026-10-25
decision-makers: [hussainweb]
---

# Host on Coolify with an image CI builds from drupal-base

## Context

The site ran on Upsun (Platform.sh). The project is being revived as an example of a typical Drupal build, and Axelerant runs its own Coolify servers, so hosting moved there. Coolify can build images on the server or pull them from a registry, and the image itself could be written from scratch or based on an existing one.

## Decision

- The production image builds `FROM hussainweb/drupal-base`, the FrankenPHP variant, rather than a hand-written PHP image. `docker/Caddyfile` copies the base image's Caddyfile and adds the project's rules.
- CI builds the image on every run and, on `main`, pushes it to `ghcr.io/contrib-tracker/backend`. Coolify only pulls it; nothing is built on the server.
- MariaDB and Valkey run inside the same `docker-compose.yml` stack as the site.
- After the tests pass on `main`, CI calls Coolify's deploy webhook. The image's entrypoint runs `drush deploy` before the web server starts, so a container whose update fails never becomes healthy and Coolify keeps the old one.

## Consequences

- What runs in production is exactly the image CI built, and any earlier build can be rolled back to by its `sha-` tag.
- Updates to PHP, FrankenPHP and Caddy come from the base image. `docker/Caddyfile` has to be kept in step with it by hand.
- Merging to `main` deploys to production straight away. There is no staging environment and no approval step.
- The site moved to Coolify on 2026-12-11. See [hosting](../hosting.md) for how it is set up.
