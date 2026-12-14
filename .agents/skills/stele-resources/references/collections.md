# Collections Reference (ADRs, runbooks, audit findings)

Read this before writing an ADR, a runbook or a technical audit finding in a Stele-published repository, or before adding `collections:` to a `.stele.yml`.

A **collection** is a folder whose Markdown files Stele lists as a generated table on the folder's landing page. Each file is an **item**. The list is rebuilt on every sync from the items' frontmatter, so the frontmatter you write *is* the list: **never hand-maintain an index of items in the folder's README** — write the item file and its frontmatter, and Stele lists it.

## Types and where they live

Three built-in types; a repository cannot define more.

| | ADR | Runbook | Audit finding |
|---|---|---|---|
| Name in `collections:` | `adr` | `runbook` | `finding` |
| Conventional folder (a collection with no config) | `docs/adr/` | `docs/runbooks/` | `docs/audits/` |
| Item file | one `.md` per decision, `0001-short-title.md` by convention | one `.md` per alert, `<alert-name>.md` by convention | one `.md` per finding |

- A folder is a collection **only** by being one of those exact repo-root paths or by `collections:` in its own (or an ancestor's) `.stele.yml`. File names and frontmatter never make a folder a collection, and a `type:` field never sets an item's type.
- A collection covers its subfolders. One folder, one type.
- Elsewhere: `collections: adr` in that folder's `.stele.yml`. Block form `{ kind, append, status_field }`; `collections: none` turns a folder (conventional or not) and its subtree off. Full setting reference: `references/manifest.md`.

## Item frontmatter

Standard fields per type. Anything else is kept as an extra property and not interpreted (write `decision-makers`, not `deciders`: `deciders` is not read as `decision-makers`).

| Type | Fields | Values Stele knows |
|---|---|---|
| ADR | `title`, `status`, `date` (YYYY-MM-DD), `decision-makers`, `consulted`, `informed` | `status`: `proposed`, `accepted`, `rejected`, `deprecated`, `superseded` |
| Runbook | `title`, `owner`, `last_verified` (YYYY-MM-DD), `verification_method`, `alert` | no status; listed as **Stale** when `last_verified` is over 180 days old |
| Audit finding | `title`, `status`, `severity` | `status`: `open`, `in-progress`, `deferred`, `resolved`, `accepted-risk`; `severity`: `critical`, `high`, `medium`, `low` |

- **Title**: frontmatter `title`, else the first H1, else the file name.
- Status and severity match case-, space-, hyphen- and underscore-insensitively. Prefer the exact values above. An unknown value is shown verbatim with a sync warning.
- Status is read from **frontmatter**. An ADR whose frontmatter has no status falls back to the first paragraph of its `## Status` section (adr-tools, MADR 2): a bare word, or the word followed by a sentence; only the word is read, and a reference after `Superseded by` is never a relation. Prefer frontmatter, which always wins. A collection that keeps status under another key sets `status_field` in its `collections:` block.
- A runbook's `alert:` field is shown as written; it is not joined to the alerts file.

```markdown
---
title: Use Postgres for collection records
status: accepted
date: 2026-10-07
decision-makers: [hw]
supersedes: [0003-store-records-in-s3]
---

# Use Postgres for collection records
```

## Item ids and relations

An item's **id** is its path relative to the collection folder, without `.md`: `0007-use-postgres`, `network/0003-open-ports`. The leading number is not an id: never write `supersedes: [3]` or `[0003]`.

Relations link items in the **same collection** only. Write the **forward** direction only, as a list of ids; Stele derives the inverse and shows both on each item's page and in the list.

| Type | Write | Stele derives |
|---|---|---|
| ADR | `supersedes: [<id>]` on the **newer** record | "Superseded by" on the older one, which is then listed as `superseded` whatever its own status says |
| ADR, runbook, finding | `related: [<id>]` | "Related" on the other item |
| Finding | `duplicates: [<id>]` | "Duplicated by" |

- **Do not write `superseded_by` or `duplicated_by`**, and do not edit the older ADR to point at the newer one: a hand-written inverse that disagrees with the derived one is a warning, and the derived one is what shows. When superseding an ADR, add `supersedes:` to the new record and set the old record's `status: superseded`. Leaving the old one `accepted` is a warning (an own status contradicting what a relation implies); it is listed as superseded either way.
- A single id without a list, a leading `./` and a trailing `.md` are tolerated.
- A target that is not an item of this collection, or an item naming itself, is a warning.

## The collection's `README.md`

The `README.md` at a collection's root is **never an item**. Its body is the collection's introduction (rendered as the folder's landing, with the list below it). Its frontmatter holds collection fields:

- **Audit findings** only: `audited_on` (date), `scope` (text), `must_do` (a list of item ids, resolved like relations).
- ADR and runbook collections have no standard README fields.

```markdown
---
audited_on: 2026-09-15
scope: Public web app and admin panel
must_do: [0002-admin-panel-has-no-rate-limit]
---

# Security audit, September 2026
```

Counts (by status, by severity, items still to act on) are computed. Never write them into the README. A `README.md` in a subfolder is that group's intro; its frontmatter is ignored.

## Where the list appears

On the collection folder's landing (landing order in `SKILL.md`):

- below a Markdown landing (`README.md`, `index.md`, a `landing:` Markdown file, a `stele.landing: true` file), unless the collection sets `append: false`;
- as the landing when the folder has none;
- never on an HTML, TSX or JSX landing, which always wins and is served as written.

If a README already lists its items by hand, either delete the hand list (preferred: the generated one never goes stale) or set `append: false` in the folder's `.stele.yml`. Ask the user which.

ADR lists have a **#** column: the file name's leading digits (`0029` for `0029-….md`), display only. Two files with the same number are both listed with a warning; never renumber existing ADRs to fix that.

## Runbooks and alerts

The alerts join reads only the file named by `alerts_file` in `.docs/repo.yml` (path from the repo root; nothing is guessed when it is unset). The file is a JSON array:

```json
[{ "name": "QueueBacklogHigh", "runbook": "docs/runbooks/queue-backlog.md", "condition": "queue_depth > 1000 for 10m" }]
```

`runbook` is a repo-root path to the runbook file. Stele shows each alert next to its runbook in the list, a "Triggered by `<name>` (`<condition>`)" line on the runbook's page, and the gaps both ways (alerts whose runbook file is missing, runbooks no alert names). When adding a runbook for an alert, add or fix the alert's `runbook` path in the alerts file too.

## Nothing is enforced

Every problem (unknown status, missing relation target, duplicate number, missing runbook, a mistake in `collections:`) is a sync warning. No page is withheld and no sync fails because of one. Stele does not check required sections, fields or files; that is the Standard's own tooling and CI. Don't tell the user a page "won't render" because of frontmatter.
