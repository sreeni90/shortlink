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

Product code lives in `app/ShortLinks/` (alias and destination rules, unlock grants, visit counting, QR codes), `app/Actions/Links/`, `app/Policies/ShortLinkPolicy.php` and the controllers under `Links/`, `Public/` and `Operator/`.

### Tables

| Table | Purpose and constraints |
| --- | --- |
| `short_links` | `alias` (unique, kept after soft delete), `destination`, `status` (enabled or paused), `password_hash`, `expires_at`, `suspended_at` and `suspension_reason`, `revision`, `created_by`, `creation_key` (unique per workspace, makes a repeated create a no-op). Indexed on workspace and status. |
| `daily_visits` | `short_link_id`, `day_utc`, `referrer_host` (empty string for direct), `count`. Unique on the first three; incremented with one upsert. |
| `abuse_reports` | `short_link_id`, `category`, `description`, `submission_key` (unique), `reviewed_by`, `decision`, `resolved_at`. Operators only. |
| `link_changes` | `short_link_id`, `actor_id`, `action`, `revision`, `destination_host`, `at`. Records the host only, so secret query parameters never reach the audit trail. |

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

### Rules

- Every public response under `/r/` carries `Cache-Control: no-store, private`, so pausing, expiry and suspension apply to the next scan.
- Order of checks on a visit: deleted or unknown (404), suspended (410), paused (404), expired at or after `expires_at` (410), password (prompt), then redirect and count.
- Status, suspension, revision and owner are written only by actions with `forceFill`; nothing on `ShortLink` is mass assignable from a request.
