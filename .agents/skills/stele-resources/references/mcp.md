# Stele MCP Tools Reference

Stele's MCP server lives at `https://stele.axelerant.tech/mcp`. Every call acts as the person who connected it, with the same rights their Stele role gives them in the portal. This reference covers what each tool takes and returns. The server's own tool descriptions are authoritative when they differ from this file, because they ship with the server.

## Is it connected?

Look for tools named `resolve_links`, `get_sync_status`, `onboard_repo`, `list_viewers`, `invite_viewers`, `remove_viewer`, `set_access`, `rename_site`, `get_share_token` and `rotate_share_token` from a server called `stele`. Claude Code shows them as `mcp__stele__<tool>`; other clients may use a different prefix.

- **Not in your tools:** the user has not added the server. Carry on without it and suggest they follow <https://stele.axelerant.tech/docs/mcp>. For Claude Code:

  ```
  claude mcp add --transport http --scope user stele https://stele.axelerant.tech/mcp
  ```

  then `/mcp` inside Claude Code, choose **stele**, and **Authenticate**. Until the user has added it and signed in, and possibly restarted their session, you cannot use it.
- **Listed, but calls fail with an authentication error:** the sign-in expired or was revoked. Ask the user to run `/mcp` and authenticate **stele** again.

## Finding the slug

Every tool except `onboard_repo` takes a site's `slug`, the subdomain of its URL (`ps-rmg` for `https://ps-rmg.stele.axelerant.tech`). Look for it, in this order:

1. A URL the user gave you, or one in the repository's README or docs.
2. `onboard_repo`'s result, if you onboarded the repository.
3. Ask the user. Do not guess from the repository name: slugs are often shortened or chosen by hand, and a wrong slug returns `NOT_FOUND`.

## resolve_links

Read-only. Turns repository paths into live URLs.

Arguments:

- `slug` — the site.
- `paths` — 1 to 100 repository paths as they appear in the repo: `docs/overview.md`, `support/technical-audit/` (a directory resolves to its landing page), `""` or `/` for the home page. The extension may be left off when only one page matches. A `#fragment` is kept.
- `includeToken` (optional) — append the site's share token so people outside Axelerant can open the links. On a site whose access is not `link` the call fails with `ACCESS_NOT_LINK` rather than returning links that need sign-in: if the user asked to share the site outside Axelerant, call `set_access` with `"link"` and then `resolve_links` again. `NO_SHARE_TOKEN` means the site is open to the link but has no link yet. Set it only when the user asks for a link to share externally; anyone holding such a URL can read the whole site.

Result: `{slug, access, tokenIncluded, links}`, where each link is `{path, url, title}`, `{path, error: "NOT_FOUND"}`, `{path, error: "MANIFEST_INVALID", manifest, issues}` or, with `includeToken`, `{path, error: "FOLDER_NOT_LINK", url, title, access}`: the page is under a folder whose `.stele.yml` sets an `access:` that admits no share-link holder, so the URL comes back without the token. Tell the user; the person who follows that URL must sign in and be admitted by the folder's value (`restricted` means on the viewer list, `internal` means at Axelerant). Never hand it out as a share link.

`NOT_FOUND` for one path means the latest successful sync does not contain it: the path is wrong, or the push has not synced yet. Syncs take under a minute after a push. It never substitutes a nearby page. A whole-call `NOT_FOUND` error means the slug is unknown.

Typical use: after committing and pushing `commerce/pricing-analysis.md`, call `resolve_links` with `paths: ["commerce/pricing-analysis.md"]` and reply with the URL and title. If it is `NOT_FOUND`, wait a minute and try once more before telling the user the sync has not caught up.

## get_sync_status

Read-only. Which commit a site serves and how its newest sync job stands.

Arguments: `slug`.

Result: `{slug, branch, archived, state, lastSync: {commit, commitMessage, status, at}, latestJob}`. `lastSync.commit` is the full SHA being served: the push is live when it equals the commit you pushed (`git rev-parse HEAD`). `state` is `never_synced`, `queued`, `syncing`, `synced` or `failed`. `latestJob` is `{id, status, triggerType, commitSha, attempts, maxAttempts, error, createdAt, startedAt, completedAt}` or null; `commitSha` is the pushed commit for a job a push queued, else the commit a completed job built, else null. A failed job is not retried and the previous commit stays served; report `latestJob.error` to the user. Errors: `NOT_FOUND` (unknown slug), `FORBIDDEN`.

Typical use: `resolve_links` returns `NOT_FOUND` for a path you just pushed. Call `get_sync_status`; if `state` is `queued` or `syncing`, wait and retry; if `lastSync.commit` already equals your commit, the path is wrong; if `failed`, tell the user why.

## onboard_repo

Creates a site for a GitHub repository and queues its first sync. Not idempotent: call it once per repository.

Arguments:

- `repoFullName` — `owner/repo`. The Stele GitHub App must already be installed on it.
- `slug` (optional) — omit it to derive one from the repository name. Pass one only when the user asked for a specific name or the derived one is taken.
- `branch` (optional) — omit it to follow the default branch.
- `invites` (optional) — email addresses to put on the new site's viewer list. All are checked before anything is created.
- `notify` (optional, with `invites`) — email each invited address an invitation with a sign-in link to the site, as `invite_viewers` does. Pass it only when the user asked for the invitees to be emailed. At most 10 addresses; on an installation with no email transport (local development; production has one) it is refused with `EMAIL_NOT_CONFIGURED` before anything is created.

Result: `{slug, url, portalUrl, repoFullName, branch, access: "internal", firstSync: "queued", invited, notified, undelivered, signInWithGoogle}`, the last three as `invite_viewers` reports them. The site shows content after the first sync, usually within a minute.

Errors: `REPO_NOT_INSTALLED` (the App cannot see the repository; an organization owner has to install it, and retrying will not help), `SLUG_TAKEN` (pick another slug, or use the existing site if it is this repository), `INVALID_INPUT`.

## list_viewers, invite_viewers, remove_viewer

The site's viewer list: email addresses invited to it.

- `list_viewers(slug)` — read-only. `{slug, viewers: [{email, source, invitedBy, createdAt}]}`.
- `invite_viewers(slug, emails, notify?)` — 1 to 100 addresses. `{slug, added, alreadyInvited, notified, undelivered, signInWithGoogle}`. Safe to repeat. One malformed address rejects the whole call. With `notify: true`, each address in `added` is emailed an invitation from the user with a sign-in link that opens the site and works for 2 hours; `alreadyInvited` addresses get nothing (no resend; someone who needs access again opens the site and enters their email). At most 10 addresses with `notify`. `undelivered` lists addresses that were added but whose email failed: tell the user to send those people the site's URL themselves; if every address comes back undelivered, the email transport is refusing sends, so tell the user to check the portal log rather than retrying. `signInWithGoogle` lists Axelerant addresses that were added but not emailed: colleagues are never sent a sign-in link, because they sign in with Google, so tell them the site's URL. Pass `notify` only when the user asked for the invitees to be emailed. On an installation with no email transport (local development; production has one) the call fails with `EMAIL_NOT_CONFIGURED` and nothing is invited, so call again without it.
- `remove_viewer(slug, email)` — destructive; confirm with the user first. `{slug, email, removed}`; `removed` is false when the address was not on the list.

**What the list does:** a site whose access is `restricted`, `invited` or `link` (never `internal`) lets in a listed address once that person is signed in. People outside Axelerant sign in by emailed link, so on such a site an invite is all they need; the share link (`resolve_links` with `includeToken`) is only for a site whose access is `link`, for people the user cannot name. Axelerant colleagues open any `internal`, `invited` or `link` site with Google sign-in and need no invite, and are never emailed a sign-in link; a `restricted` site admits only the colleagues on its list, which is what `restricted` is for: a site only named people may open, colleagues included. Removing an address does not rotate the share token.

**How an invited person signs in** (so you can explain it): inviting sends the person nothing unless `notify` is passed, so by default the user sends them the site's plain URL, without a token. Opening it signed out leads to Stele's sign-in page, where they enter their address and get an emailed link. With `notify`, the invitation email itself carries such a link. The link opens a confirmation page, and pressing **Sign in** there is what signs them in. A link works once, for 2 hours; an expired or used one asks for the address again and sends a new one. One sign-in lasts 7 days and covers every site the address is invited to and may open. Removing an address shuts them out on their next page load. Invited people cannot use the portal, and they can use Ask where the corpus has `audience: invited` or `audience: all` (share-link viewers only on `all`). The user guide's Sharing & Access page (`/docs/sharing` on the portal) has the full account to point people at.

## set_access, get_share_token, rotate_share_token

A site's access is one of four values, each a set of people, narrowest first: `restricted` (only the people on the viewer list, Axelerant staff included), `internal` (everyone at Axelerant; the default), `invited` (everyone at Axelerant plus the viewer list, no share link) or `link` (all of that plus anyone with the link). A link site's share link is its URL with `?token=`. Anyone holding it can read the whole site without signing in; there is one per site, it does not expire, and rotating it is the only way to revoke it, which cuts off everyone who has it. All three tools are marked destructive, so the user's client may ask them to confirm. Use them only when the user asks to share a site outside Axelerant, or to stop sharing it.

- `set_access(slug, access)` — `"restricted"`, `"internal"`, `"invited"` or `"link"`. Result: `{slug, access, shareLinkActive, hasShareToken, lastRotatedBy, lastRotatedAt}`. Any value but `link` switches the link off but keeps the token, so setting `link` again brings the same link back. Setting `restricted` on a site whose viewer list is empty locks everyone out, the user included, until someone is invited; check `list_viewers` first and say so. Setting `link` on a site that has never had a token (`hasShareToken: false`) creates no link.
- `get_share_token(slug)` — `{slug, shareUrl, lastRotatedBy, lastRotatedAt}`. `shareUrl` is the home page with the token. It is the only tool besides `resolve_links` with `includeToken` that returns the token. Give the link to the user; never commit it, or put it in an issue or any file. `NO_SHARE_TOKEN` means the site is internal or has no link yet.
- `rotate_share_token(slug)` — mints a new token, so the old link stops working at once, and sets the site's access to `link` if it was not already. Result: `{slug, access: "link", lastRotatedBy, lastRotatedAt}`, never the new token; call `get_share_token` if the user wants the new link. On a site whose access is not `link`, this also needs the user's permission to change who can open the site, since it opens the site to the link; on a `link` site the rotate permission alone is enough.

To revoke a client's link and keep the site closed (a deal closed, say): `rotate_share_token`, then `set_access` with `"internal"`. To stop sharing for now and resume with the same link later, `set_access` alone.

## rename_site

`rename_site(slug, newSlug, confirm)` changes a site's slug, which is its subdomain. **Every existing link to the old address stops working and nothing redirects**, including share links people hold. Use it only when the user asks to rename a site (usually to fix a slug skipped at onboarding). Tell them that consequence and confirm the old and new slug first, then call it with `confirm: true`. Result: `{previousSlug, slug, url, warning}`; give the user the new `url`. Fails with `SLUG_TAKEN`, `INVALID_INPUT` (not a valid subdomain), `ARCHIVED` (unarchive the site first), `NOT_FOUND` or `FORBIDDEN` (needs permission to edit the site). For a few seconds the old address may still answer and the new one may still be refused.

## Errors in general

A tool failure comes back as an error result with a sentence saying what to do next, and `structuredContent.error.code` set to one of `FORBIDDEN`, `INVALID_INPUT`, `NOT_FOUND`, `NO_SHARE_TOKEN`, `ACCESS_NOT_LINK`, `EMAIL_NOT_CONFIGURED`, `REPO_ARCHIVED`, `REPO_NOT_INSTALLED` or `SLUG_TAKEN`.

`FORBIDDEN` means the user's Stele role does not allow this, and `structuredContent.error.missingPermissions` names the permission, for example `invite viewers to any site`. Retrying will not help. Tell the user which permission is missing: they can do it on a site they created, or ask a Stele admin for a role that carries it. What each role holds:

- **Staff**, everyone at Axelerant by default: onboard a repository, resync any site, and on a site they created, change its viewer list, change who can open it, rotate its share link, and edit or delete it. `resolve_links` (with or without `includeToken`), `get_share_token` and `list_viewers` work on every site.
- **Privileged**: all of that on any site.
- **Admin**: everything.

So `invite_viewers`, `remove_viewer`, `set_access` and `rotate_share_token` fail with `FORBIDDEN` for a staff user on a site someone else created. Do not work around it; say so. An error without a code is Stele's own fault; try again in a minute, and tell the user if it keeps failing.
