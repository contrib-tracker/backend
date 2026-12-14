---
title: Contribution Tracker
description: A Drupal 11 site that records the open source contributions Axelerant's team makes, pulling most of them in automatically from drupal.org and GitHub.
weight: 0
---

# Contribution *Tracker*

## What it does

Contribution Tracker keeps a record of the community work Axelerant's team does, so it can be counted, reported on and recognised.

It holds three kinds of contribution:

- **Code contributions**, such as patches, merge requests and pull requests, with the issue each one belongs to. These are imported automatically.
- **Event contributions**, such as talks, workshops and volunteering at DrupalCons, camps and meetups.
- **Non-code contributions**, such as documentation, mentoring and community support.

Everyone signs in with Google. The `/contribution-count` page shows the totals.

## How contributions arrive

Each team member adds their drupal.org and GitHub usernames to their profile, and cron does the rest.

```mermaid
flowchart LR
  cron["Cron<br/>every 20 minutes"] --> manager["ct_manager<br/>queues each user"]
  manager --> queue[("ProcessUsers queue")]
  queue --> drupal["ct_drupal<br/>drupal.org API"]
  queue --> github["ct_github<br/>GitHub GraphQL API"]
  drupal --> storage["ContributionTrackerStorage<br/>issues and code contributions"]
  github --> storage
  storage --> slack["Slack<br/>new contributions from the last hour"]
```

`ct_manager` defines a `ContributionSource` plugin type. `ct_drupal` and `ct_github` each provide one, so a new source is a new plugin. See [custom modules](./custom_modules.md) for what each module does, and [content structure](./content_structure.md) for the content types and vocabularies.

## The stack

| Layer | What runs it |
|---|---|
| Application | Drupal 11.5 on PHP 8.5, managed with Composer and Drush 13 |
| Web server | FrankenPHP, from the `hussainweb/drupal-base` image |
| Database and cache | MariaDB 12.3 and Valkey |
| Theme | `ct`: single directory components and plain modern CSS |
| Hosting | A Docker Compose stack on self-hosted Coolify |
| Local development | DDEV, with a sanitized copy of the data from restic snapshots |
| Errors | Sentry |

## Where to go next

- [Local setup](./local_setup.md) gets a working copy running in DDEV.
- [Hosting](./hosting.md) covers the production stack on Coolify, its backups and how to restore them.
- [Decisions](./adr/) records why the project is built the way it is.

The code lives in the [`contrib-tracker/backend`](https://github.com/contrib-tracker/backend) repository on GitHub.
