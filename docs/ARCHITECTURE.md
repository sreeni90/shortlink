# Architecture

## Layout

```text
app/Actions/         One class per state-changing use case (workspaces, files, accounts)
app/Http/Requests/   Input validation and normalization
app/Http/Middleware/ Workspace resolution, installer gate, security headers
app/Livewire/        Interactive workspace screens (members, settings)
app/Policies/        Workspace and file permissions
app/Support/         Outbox, installer, backups, settings, CSV, activity log
database/migrations/ Ordered, forward-compatible schema changes
resources/views/     Blade pages and components
tests/Feature/       Policy, workflow, isolation and shared check tests
docs/                Install, hosting, upgrade, recovery and checks
```

## From request to commit

1. `ResolveWorkspace` loads `/w/{ws}` through the signed-in user's active membership. Anything else is a 404. Child records are loaded through the workspace (`$workspace->attachments()->whereKey(...)`), never by id alone.
2. A Form Request or Livewire `validate()` checks input. A policy is checked on every mutation. Only validated values reach the action.
3. The action writes related rows in one transaction and records activity. Email is recorded in the outbox in the same transaction and attempted after commit.
4. HTML writes answer with 303 and a status message. Disallowed actions are 403, inaccessible records 404.

Livewire components use the `BelongsToWorkspace` trait: the workspace id is `#[Locked]`, and the membership is re-resolved on every request, so removing a member takes effect on their next click.

## Identity and roles

| Role | Stored as | Can |
| --- | --- | --- |
| Member | `memberships.role = member` | Daily work, files. |
| Manager | `memberships.role = manager` | Workspace settings, activity log, exports. |
| Owner | `workspaces.owner_user_id` | Invitations, roles, removal, transfer, deletion. |
| Operator | `users.is_operator` | Installation settings only. No implicit workspace access. |

Registration never grants a membership. Invitations are accepted once, by POST, with the matching verified address.

## Tables

`users`, `workspaces`, `memberships`, `invitations`, `activity_logs`, `deliveries`, `attachments` and `settings`. Invitation tokens are stored as a SHA-256 digest for lookup and encrypted with the `APP_KEY` so the email can be rebuilt on retry. Deliveries store the recipient, kind and subject, never the message body.

## Email outbox

`Outbox::record()` writes a delivery with a unique `event_key`. `Outbox::attempt()` claims it with a lease, rebuilds the message from current state (a revoked invitation is cancelled, not sent), and records success or a short error code. Failures back off exponentially and stop after five tries. SMTP can accept a message just before a process dies, so the outbox can send twice in rare cases; each attempt carries a stable Message-ID.

## Installer

`Installation::state()` is `installed` when the flag file exists or the database holds an `installed_at` setting, so a lost flag file never reopens setup. The installer refuses to run without a 32+ byte secret in a private file, compares it in constant time, rate-limits attempts, runs read-only checks, refuses non-empty databases, writes `.env` atomically, journals each step for safe resumption and deletes the secret when done.

## Adding a product feature

1. Add a migration with `workspace_id` and indexes for common filters.
2. Add a model, an action per use case and a policy method on `WorkspacePolicy` or a new policy.
3. Put routes inside the `w/{ws}` group and load records through the workspace.
4. Add feature tests for the happy path, a role that is refused (403) and a cross-workspace replay (404).
5. Add new tables to the isolation test and check that `starter:backup` picks them up (it backs up every table that is not a framework table).

## ShortLink

Product code lives in `app/ShortLinks/` (alias, destination and hostname rules, unlock grants, visit counting, QR codes, the CSV reader, the DNS resolver and the API's link shape), `app/Actions/Links/`, `app/Actions/Domains/`, `app/Actions/ApiKeys/`, the middleware `AuthenticateApiKey` and `BrandedHost`, `app/Policies/ShortLinkPolicy.php` and the controllers under `Links/`, `Public/` and `Operator/`.

### Tables

| Table | Purpose and constraints |
| --- | --- |
| `short_links` | `alias` (unique, kept after soft delete), `destination`, `status` (enabled or paused), `password_hash`, `expires_at`, `suspended_at` and `suspension_reason`, `revision`, `created_by`, `creation_key` (unique per workspace, makes a repeated create a no-op). Indexed on workspace and status. |
| `daily_visits` | `short_link_id`, `day_utc`, `referrer_host` (empty string for direct), `count`. Unique on the first three; incremented with one upsert. |
| `abuse_reports` | `short_link_id`, `category`, `description`, `submission_key` (unique), `reviewed_by`, `decision`, `resolved_at`. Operators only. |
| `link_changes` | `short_link_id`, `actor_id`, `action`, `revision`, `destination_host`, `at`. Records the host only, so secret query parameters never reach the audit trail. |
| `link_domains` (0.2.0) | `workspace_id`, `hostname` (unique per workspace), `verification_token`, `verified_hostname` (set only while verified; unique, so one workspace at a time serves a host), `verified_at`, `last_checked_at`, `failed_checks`, `suspended_at`, `suspension_reason`, `suspended_by`, `created_by`. |
| `short_links.link_domain_id` (0.2.0) | The branded domain chosen at creation, or null for the site's own address. Never changed afterwards, so the printed address stays fixed. |
| `api_keys` (0.2.0) | `workspace_id`, `user_id` (the key acts with this person's rights), `name`, `prefix` (shown to tell keys apart), `token_hash` (SHA-256, unique; the key itself is never stored), `scopes`, `last_used_at`, `revoked_at`, `revoked_by`. |
| `bulk_imports` (0.2.0) | `workspace_id`, `user_id`, `import_key` (unique per workspace, makes a repeated upload a no-op), `filename`, row counts and the per-row `results` behind the downloadable result file. Purged after 30 days. |

### Routes

| Method and path | Access and behavior |
| --- | --- |
| `GET /w/{ws}/links`, `/links/create`, `/links/{id}`, `/links/{id}/edit` | Member. Library, new-link form, results and edit form. |
| `POST /w/{ws}/links` | Member. Reserves the alias through the unique index; a generated alias retries up to 5 times. |
| `PATCH /w/{ws}/links/{id}` | Author, manager or owner. Increments the revision, which invalidates old unlock grants. |
| `POST /w/{ws}/links/{id}/status`, `DELETE /w/{ws}/links/{id}` | Author, manager or owner. Pause, resume, delete. Resume is refused while suspended. |
| `GET /w/{ws}/links/{id}/qr` | Member. SVG, or PNG with `?format=png` when GD is present. Encodes the alias address only. |
| `GET /w/{ws}/links/{id}/export` | Manager or owner. Streams aggregate rows as CSV. |
| `GET /r/{alias}` | Public. Checks suspension, status, expiry, destination and password grant on every request, then answers `302` with `no-store, private`. |
| `POST /r/{alias}/unlock` | Public. Checks the hash and grants session access for the current revision. Wrong passwords are rate limited per address and per link. |
| `GET /report`, `POST /report`, `POST /reports/{alias}` | Public, throttled. Report a link without following it. |
| `GET /operator/links`, `POST /operator/links/{id}/suspend`, `/restore`, `POST /operator/reports/{id}/dismiss` | Operator. The handbook names these `/admin/...`; they follow the starter's `/operator` prefix here. |
| `GET /w/{ws}/links/import`, `POST /w/{ws}/links/import` | Member, throttled. `mode=check` reports each row and creates nothing; `mode=create` creates the rows that pass through `CreateShortLink`, one creation key per line. |
| `GET /w/{ws}/links/import/{id}`, `/result.csv`, `GET /w/{ws}/links/import/template.csv` | The importer, or a manager or owner. Result screen and spreadsheet-safe result file. |
| `GET/POST /w/{ws}/domains`, `POST /w/{ws}/domains/{id}/verify`, `DELETE /w/{ws}/domains/{id}` | Manager or owner. Add, verify by DNS TXT (throttled), remove (refused while links use it or while suspended). |
| `GET/POST /w/{ws}/api-keys`, `DELETE /w/{ws}/api-keys/{id}` | Verified manager or owner. The new key is in the create response only (`no-store`), never flashed or logged. |
| `GET /operator/domains`, `POST /operator/domains/{id}/suspend`, `/restore` | Operator. Per-domain abuse handling. |
| `GET /api/v1/links`, `GET /api/v1/links/{id}`, `POST /api/v1/links`, `DELETE /api/v1/links/{id}` | API key with `links:read` or `links:write`. The key decides the workspace. Rate limited per key; failed keys per address. |

### Rules

- Every public response under `/r/` carries `Cache-Control: no-store, private`, so pausing, expiry and suspension apply to the next scan.
- On a verified branded host, `BrandedHost` allows only the redirect, unlock and report routes, and the redirect only finds that domain's links. A claimed but unverified host answers `404` to everything.
- Order of checks on a visit: deleted or unknown (404), suspended link or suspended domain (410), paused (404), expired at or after `expires_at` (410), password (prompt), then redirect and count.
- Branded hosts that serve links count as this installation's own hosts, so links may not point at them.
- An API key is checked on every request: unrevoked, its creator still an active, verified manager or owner of its workspace, and the route's scope present.
- Status, suspension, revision and owner are written only by actions with `forceFill`; nothing on `ShortLink` is mass assignable from a request.
