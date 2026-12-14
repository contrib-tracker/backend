# How a repository path becomes a URL

Use this only when the Stele MCP server is not connected. When `resolve_links` is in your tools, call it instead: it reads the site's latest sync and cannot be wrong about the route. A URL built from these rules is a prediction, so give it to the user as one (see the end of this file).

## The rule

**A file is served at its path in the repository.** The URL is `https://<slug>.stele.axelerant.tech/` followed by that path, adjusted as below. Nothing else moves a file:

- **`roots` and `exclude` decide which files are published, never where.** With `roots: [knowledge/]`, `knowledge/drupal/architecture.md` is served at `/knowledge/drupal/architecture`, not at `/drupal/architecture`. The listed directory stays in every URL.
- **A root `landing:` changes what `/` shows, not any other URL.** `landing: knowledge/README.md` makes the site's home page show that file, which makes the site look as if it starts at `knowledge/`. It does not. Every other page keeps its `knowledge/` prefix.
- **Only `build.output` rebases paths, and only inside its own directory.** A folder with `build: {output: dist/}` serves `dist/` as the folder itself: `architecture/c4/dist/index.html` is served at `/architecture/c4/`. Files the build did not produce are not served at all.

Then adjust the path:

1. **A renderable page (`.md`, `.html`, `.htm`, `.tsx`, `.jsx`) drops its extension**: `docs/plan.md` → `/docs/plan`.
2. **Unless another renderable file in the same folder has the same name.** `upgrade.md` next to `upgrade.html` keeps the extension on both, `/…/upgrade.md` and `/…/upgrade.html`, because the bare `/…/upgrade` could only name one of them.
3. **A folder's landing page is served at the folder, with a trailing slash**: `docs/runbooks/README.md` → `/docs/runbooks/`. Work out which file is the landing page from the order in SKILL.md, "Landing-page resolution": the folder's own `.stele.yml` `landing:` first, then `index.html`, `index.htm`, `index.jsx`, `index.tsx`, `index.md`, `README.md`, then a Markdown file with `stele.landing: true` in its frontmatter. A `README.md` that loses to a `landing:` or an `index.*` is an ordinary page (`/docs/runbooks/README`).
4. **Anything else is served as is, extension included**: images, PDFs, CSV and other assets.
5. **A heading link adds `#` and the heading's slug**: `/docs/plan#rollback`.

## Worked example

The rows below are checked against Stele's own URL code by a test (`apps/portal/src/__tests__/skill-url-examples.test.ts`), so they are what a sync of this repository serves. If you change them, run the portal's tests.

The repository has two manifests:

```yaml
# .stele.yml
roots:
  - knowledge/
landing: knowledge/README.md
```

```yaml
# knowledge/runbooks/.stele.yml
landing: overview.md
```

<!-- url-examples:start -->
| Repository path | Served at | Why |
|---|---|---|
| `README.md` | not published | Directly in the root, so under no entry in `roots` |
| `scratch/notes.md` | not published | Not under `knowledge/` |
| `knowledge/README.md` | `/knowledge/` | The landing page of `knowledge/`. The root `landing:` makes `/` show it as well, but its URL keeps the folder |
| `knowledge/drupal/architecture.md` | `/knowledge/drupal/architecture` | Extension dropped; `knowledge/` stays |
| `knowledge/drupal/index.html` | `/knowledge/drupal/` | `index.html` is the folder's landing page |
| `knowledge/drupal/upgrade.md` | `/knowledge/drupal/upgrade.md` | `upgrade.html` has the same name, so both keep their extension |
| `knowledge/drupal/upgrade.html` | `/knowledge/drupal/upgrade.html` | As above |
| `knowledge/runbooks/overview.md` | `/knowledge/runbooks/` | Named by the folder's `landing:` |
| `knowledge/runbooks/README.md` | `/knowledge/runbooks/README` | `landing:` wins, so this is an ordinary page |
| `knowledge/diagrams/flow.png` | `/knowledge/diagrams/flow.png` | An asset is served as is |
<!-- url-examples:end -->

## The host

The host is `<slug>.stele.axelerant.tech`. Find the slug as [`mcp.md`](mcp.md), "Finding the slug", says: a URL the user gave you or one in the repository's README or docs, else ask the user. Never derive it from the repository name; slugs are often shortened or chosen by hand.

## Telling the user

A URL you built by hand has not been checked against the site. When you give one:

- **Say it is the expected URL, not a confirmed one**, and give the repository path next to it, so the user can find the page from the file browser (`/_browse`) if the URL is wrong.
- **Never write "here is the live link"** or present it as tested. You cannot open it: the site needs sign-in.
- **Suggest connecting the MCP server** (<https://stele.axelerant.tech/docs/mcp>), which returns checked URLs.
