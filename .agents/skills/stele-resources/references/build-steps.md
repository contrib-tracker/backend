# Build Steps Reference

Stele can run a build command for a directory at sync time and serve the resulting output as that directory's content. This lets you commit only the *source* files for diagrams or generated docs; Stele rebuilds them on every push.

## Available tools in the build environment

The Stele worker container is the only place build commands run. It ships with a **fixed, small set of tools**:

| Tool | Purpose |
|---|---|
| `node` / `npm` / `npx` | Node 24, full npm registry access |
| `git` | For commands that introspect git history |
| `dot` (graphviz) | Direct rendering of `.dot` / `.gv`, and used as a backing renderer by some tools |
| `likec4` | LikeC4 CLI, pre-installed globally |
| `d2` | Terrastruct's D2 binary, pre-installed |
| `curl` | Generic fetch for build scripts |

**Anything not in this list will not be available.** A `build.command` that calls `plantuml`, `mmdc`, `structurizr`, `puppeteer`-driven tools, language toolchains (Python, Go, Java, Ruby, Rust), or any system package outside this list **will fail at sync time** with a "command not found" error. If you need a tool that isn't here, ask the maintainers to add it to the worker image — do not assume it's available because it works on your laptop.

`npx`-based tools that are pure-npm and have no native dependencies (e.g. esbuild, vite, marked, typedoc) will work, but pay a download cost on every sync because the build sandbox uses a fresh `npm` cache under `/tmp`.

## How `build` works

Declare a `build` block in the directory's `.stele.yml`:

```yaml
# architecture/c4/.stele.yml
exclude:
  - dist/404.html
build:
  command: likec4 build . --output-single-file
  output: dist/
```

What happens during sync:

1. The worker `cd`s into the directory containing the `.stele.yml` and runs `command`.
2. The command must produce its files inside the directory named by `output`.
3. When indexing, Stele **only looks at `output/`** for that directory and **rebases** its contents up. So `architecture/c4/dist/index.html` is served at `architecture/c4/index.html` (which then wins landing resolution for that folder).
4. The build's source files (`.c4`, `.likec4`, `.d2`, etc.) are **not** indexed as pages — only the output is. Source files are still in Git, just not on the rendered site.
5. `exclude` applies to the output by its **path on disk**, which is why the example says `dist/404.html` rather than the rebased `404.html` shown in the file browser. `.gitignore` does not apply to the output, so gitignoring `dist/` is safe.

Constraints:

- **2-minute timeout** per build. Slow builds will fail the sync.
- **`build` does not inherit.** Each directory declares its own. Nesting a directory with `build` inside another directory with `build` is unusual — the inner build runs in its own subtree.
- **The command must succeed** (non-zero exit → the whole sync fails for this site, with the error visible in the portal).
- **No persistent state between syncs.** Each sync starts with a fresh clone and a fresh `/tmp`. Don't rely on cached node_modules or build artifacts from a previous run.

## LikeC4

1. Author the model in `.c4` / `.likec4` files inside a dedicated folder (e.g. `architecture/c4/`).
2. Add a `.stele.yml` to that folder:

   ```yaml
   exclude:
     - dist/404.html
   build:
     command: likec4 build . --output-single-file
     output: dist/
   ```

3. Commit the LikeC4 sources. **Do not commit `dist/`** — add it to `.gitignore`. Stele rebuilds on every sync.
4. Push. The folder renders as the LikeC4-generated HTML; `architecture/c4/` resolves to the diagram.
5. If the folder (or an ancestor) has an `ask:` block and you want the assistant to answer from the model, add `sources: ["**/*.likec4"]` to that block — the sources are not published, so they are not readable by default. They then cite the rendered diagram page (`/architecture/c4/`) automatically; there is nothing further to declare. See "Where citations point" in `manifest.md`.

When you add a new LikeC4 diagram folder, mirror an existing one's `.stele.yml` rather than authoring from scratch.

## D2

D2 produces SVG (or PNG/PDF) from `.d2` source files. The simplest setup:

1. Author your diagram in `architecture.d2` inside a dedicated folder (e.g. `infra/d2/`).
2. Add a `.stele.yml` that builds an HTML wrapper around the SVG so the folder has a landing page:

   ```yaml
   build:
     command: |
       mkdir -p dist
       d2 architecture.d2 dist/architecture.svg
       printf '<!doctype html><meta charset=utf-8><title>Architecture</title><style>body{margin:0;padding:24px;font-family:system-ui}svg{max-width:100%;height:auto}</style>' > dist/index.html
       cat dist/architecture.svg >> dist/index.html
     output: dist/
   ```

3. Commit `architecture.d2`; gitignore `dist/`.

For multiple diagrams in the same folder, generate one SVG per source and produce an `index.html` that lists/embeds them. D2 also has a `--watch`-friendly directory mode (`d2 . dist/`) — check `d2 --help` for current flags.

## Graphviz (`.dot` / `.gv`)

Graphviz is already in the image, so a folder of `.dot` files can be rendered to SVG directly:

```yaml
build:
  command: |
    mkdir -p dist
    for f in *.dot; do
      dot -Tsvg "$f" -o "dist/${f%.dot}.svg"
    done
    printf '<!doctype html><title>Diagrams</title><h1>Diagrams</h1>' > dist/index.html
    for f in dist/*.svg; do
      printf '<h2>%s</h2><img src="%s">' "$(basename "$f" .svg)" "$(basename "$f")" >> dist/index.html
    done
  output: dist/
```

## Mermaid (no build needed)

For lighter diagrams, prefer Mermaid in a Markdown file — it renders client-side in the browser, no build step, no `.stele.yml`, and no dependence on what's installed in the worker image:

````markdown
```mermaid
flowchart LR
    A[Push to Git] --> B[Webhook fires]
    B --> C[Stele syncs]
    C --> D[Site updated]
```
````

Mermaid supports flowcharts, sequence diagrams, class diagrams, state diagrams, Gantt charts, and more (see [mermaid.js.org](https://mermaid.js.org/)).
