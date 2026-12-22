# ShortLink

Self-hosted campaign links. Give a campaign a short, editable address and a printable QR code, stop it the moment you need to, and count the redirects that actually happened.

A café prints `/r/lunch` on a flyer. The link opens today's menu PDF. A manager sets it to expire at closing time, swaps the menu before lunch without reprinting anything, and exports the totals at the end of the campaign.

Status: **0.2.0** adds API keys, bulk links from CSV and branded domains ([releases](https://github.com/sreeni90/shortlink/releases)). Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`).

## What it does

- **New link:** paste an http(s) address, keep the suggested alias, type your own (4 to 40 lowercase letters, digits and dashes) or let it pick one. The exact public address is shown before you save.
- **Protection:** an optional password and an expiry time entered in the workspace's timezone. The password page never shows the destination.
- **Link library:** filter by status, search, edit the destination, copy the address, pause or resume, download the QR code as SVG or PNG. An operator suspension is shown apart from the owner's own status.
- **Results:** successful redirects by UTC day and by referring site, with a CSV export for managers. Only the referrer's host is stored, never its path or query.
- **Abuse review:** anyone can report an alias without following it. Installation operators suspend a link with a reason and can restore it later.
- **Branded domains:** a workspace adds a domain such as `go.example.com`, proves it controls it with a DNS TXT record, and creates links like `go.example.com/r/lunch`. Operators can suspend a whole domain. See [Branded domains](#branded-domains).
- **Bulk links from CSV:** upload up to 500 links at once. "Check the file" lists every row's problems and creates nothing; "Create links" creates the rows that pass and gives you a result file with each short address or the reason a row was refused. See [Bulk links](#bulk-links-from-csv).
- **API keys:** managers make workspace keys for a small REST API that lists, creates and deletes links. Keys are shown once, stored only as a SHA-256 fingerprint, scoped, revocable and rate limited. See [API](#api).
- **Everything from the starter:** accounts, workspaces with roles, invitations, private files, an email outbox, a browser installer and portable backups. It runs on ordinary shared hosting.

### How a link behaves

| State | What a visitor gets |
| --- | --- |
| Enabled | `302` to the destination with `Cache-Control: no-store, private` |
| Password set, not unlocked | A password page (the destination is not shown). Unlocking lasts 30 minutes for the current revision of the link. |
| Paused, deleted or unknown | `404` |
| Expired (at or after `expires_at`) | `410` until someone renews it |
| Suspended by the operator | `410`. Suspension wins over renewal, edits and resuming. |
| On a domain the operator suspended | `410`, on the branded domain and on this site's own address |

Redirects are always `302`, never `301`, and never cached, so pausing a campaign also stops QR codes that were already scanned once. Any edit increments the link's revision, which signs out visitors who unlocked an earlier version. Deleted aliases stay reserved.

Password prompts, wrong passwords, HEAD requests and known link-preview bots are not counted as redirects. Five wrong passwords from one address within a minute (or thirty for one link) pause further attempts.

The server never fetches a destination. It refuses other schemes, user names or passwords inside the address, malformed or disguised numeric hosts, and addresses that point back into this installation.

## Who can do what

| Role | Can |
| --- | --- |
| Member | Create links (one at a time or from a CSV file), edit, pause and delete their own links, see results and QR codes for every link in the workspace, see their own CSV imports |
| Manager and owner | Everything above for every link, export redirect counts, see every CSV import, add and verify branded domains, make and revoke API keys, plus the starter's workspace settings |
| Operator | Review abuse reports, suspend and restore any link or any branded domain. No other workspace access. |

Anonymous link creation is not possible: links are created by verified workspace members only.

## Branded domains

1. A manager opens **Domains**, adds `go.example.com` and gets a TXT record to publish:
   name `_shortlink-challenge.go.example.com`, value `shortlink-verification=<token>`.
2. After publishing it, **Check DNS** looks the record up. Only DNS is asked; the server never loads a page on the domain. Several workspaces may claim the same host while waiting, but only the first to verify it can hold it.
3. The domain must also reach this installation: a CNAME (or A record) pointing at this site, added to the web server (an alias or parked domain on shared hosting) with a TLS certificate. That part is done by whoever runs the server; see [Hosting](docs/HOSTING.md#branded-domains). `SHORTLINK_DOMAIN_TARGET` sets the host shown as the CNAME target.
4. New links can then choose the domain. It is part of the printed address, so it cannot be changed later.

How a branded host behaves:

- It serves only its own workspace's links, their password prompts and the report form. Sign-in, the dashboard and the API return `404` there. A host that is claimed but not verified serves nothing.
- Every link also keeps working at this site's own `/r/<alias>` address.
- Each day `domains:recheck` looks the TXT record up again. After 3 missing results in a row the domain stops serving until it is verified again, so a host that changed hands is not kept. A failed lookup (timeout) does not count.
- A domain cannot be removed while links use it, because their printed addresses would break.
- **Abuse handling:** operators find every domain under **Domains review**. Suspending a domain stops all of its links at once, on the domain and on this site's address, with a recorded reason. Its workspace cannot remove or re-verify it until an operator restores it, and no other workspace can claim it meanwhile. Reported links show their domain on the abuse review screen, with a link to review the domain.

## Bulk links from CSV

**Links → Import CSV** takes a UTF-8 CSV file with a header row, up to 500 links and 1 MB:

| Column | |
| --- | --- |
| `destination` | Required. An http:// or https:// address, checked like the form |
| `alias` | Optional. Empty gets a random alias |
| `expires_at` | Optional. `YYYY-MM-DD HH:MM` in the workspace's timezone |
| `domain` | Optional. A verified branded domain of the workspace |

Each row is checked and created on its own, so one bad row never stops the others. Sending the same upload twice (a double click, a retry) creates nothing new. The result file (`line, destination, alias, short_url, result, message`) can be downloaded for 30 days and is safe to open in a spreadsheet. A template is on the import screen.

## API

Managers make keys under **API keys**, choosing `links:read`, `links:write` or both. A key is shown once and works for its workspace only. It acts with its creator's rights and stops working if that person is no longer a manager there. Revoking a key takes effect on the next request.

Send the key as a bearer token. Each key may make 60 requests a minute (`SHORTLINK_API_PER_MINUTE`); responses carry `X-RateLimit-Limit` and `X-RateLimit-Remaining`, and a `429` carries `Retry-After`. Failed key attempts are limited per address too.

| Request | Permission | Result |
| --- | --- | --- |
| `GET /api/v1/links?status=active&page=2` | `links:read` | 50 links a page, newest first. `status` is `all`, `active`, `paused`, `expired` or `suspended`. |
| `GET /api/v1/links/{id}` | `links:read` | One link |
| `POST /api/v1/links` | `links:write` | `201` with the new link. JSON body: `destination` (required), `alias`, `password`, `expires_at` (ISO 8601, UTC when no offset), `domain`. An `Idempotency-Key` header (a UUID) makes a retry return the first link with `200`. |
| `DELETE /api/v1/links/{id}` | `links:write` | `204`. The alias stays reserved. |

```bash
curl -X POST https://links.example.org/api/v1/links \
  -H "Authorization: Bearer slk_..." \
  -H "Content-Type: application/json" \
  -d '{"destination": "https://example.com/menu.pdf", "alias": "lunch", "expires_at": "2027-03-31T18:00:00+05:30"}'
```

A link looks like this (passwords are never returned):

```json
{"data": {"id": 12, "alias": "lunch", "url": "https://go.example.com/r/lunch", "destination": "https://example.com/menu.pdf",
  "domain": "go.example.com", "status": "enabled", "state": "active", "password_protected": false,
  "expires_at": "2027-03-31T12:30:00Z", "redirects": 41, "created_at": "2026-12-23T09:00:00Z", "updated_at": "2026-12-23T09:00:00Z"}}
```

Errors are JSON with a `message`; validation errors (`422`) also list `errors` by field. `401` means no key, a wrong key or a revoked key; `403` means the key lacks the permission or its creator is no longer a manager.

## Demo script

1. Create a link with an expiry and download its QR code.
2. Open the link in a private window and check that the count went up on the link's page.
3. Pause the campaign and scan the QR code again: it now returns "not found".
4. Download the CSV template from **Links → Import CSV**, add a few rows (one with a bad address), check the file, then create the links and download the result.
5. Make an API key with `links:write`, create a link with `curl`, then revoke the key and repeat the request: it gets `401`.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/links-360.png" alt="Link library at 360 px with a long alias and address" width="200">
<img src="docs/screenshots/link-360.png" alt="Link details at 360 px" width="200">
<img src="docs/screenshots/password-prompt-360.png" alt="Password prompt for a protected link at 360 px" width="200">
</p>

<p>
<img src="docs/screenshots/domains-360.png" alt="Branded domains at 360 px with the TXT record to publish" width="200">
<img src="docs/screenshots/import-result-360.png" alt="Bulk import result at 360 px with refused rows" width="200">
<img src="docs/screenshots/api-keys-360.png" alt="API keys at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI). `gd` is optional and enables PNG QR codes. |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Set `APP_URL` to the address people will see, because QR codes and copied links are built from it.

## Download and install

From v0.1.1 on, each [release](https://github.com/sreeni90/shortlink/releases) has an install ZIP, `shortlink-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

v0.1.0 has no ZIP on its release page. Install it from source (`composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then the steps under "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md)), or build the ZIP yourself from the `v0.1.0` tag with `scripts/build-release.sh 0.1.0`.

## Quick start

From the release ZIP on shared hosting, follow [docs/INSTALL.md](docs/INSTALL.md). From source:

```bash
git clone https://github.com/sreeni90/shortlink.git && cd shortlink
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set APP_URL and DB_* in .env, create the empty database
php artisan migrate
php artisan starter:install
php artisan serve
```

Sign in, open your workspace and choose **Links → New link** (or **Import CSV**). Managers find **Domains** and **API keys** in the workspace menu. Operators find reports under **Abuse review** and domains under **Domains review**. The public report form is at `/report`.

Run the tests with `php artisan test` (SQLite by default). The MySQL-family checks, including two processes claiming the same alias at once, run when `DB_*`, `RESTORE_TEST_DB_DATABASE` and `RACE_TEST_DB_DATABASE` point at a MySQL or MariaDB server; CI does this on every push.

## Known limits

- Branded domains need the web server and its TLS certificate set up by whoever runs the installation; the app cannot do that from PHP. Branded addresses use `/r/<alias>` like the site's own.
- API keys cover links only (list, read, create, delete). Editing, pausing and redirect counts per day are not in the API yet.
- A CSV import runs during the upload request, so very slow servers may need a higher PHP time limit for 500 rows.
- Bot detection is a user-agent list, so some previews may be counted and unusual browsers may be missed.
- Counts are per UTC day. There is no per-visitor data and no unique-visitor count.
- Reporters get no reply; reports go to operators only.
- The keyboard pass at 360 px is scripted in headless Chrome; it has not been tried with a screen reader or on a real phone.

## Documentation

- [Install](docs/INSTALL.md), [Hosting](docs/HOSTING.md), [Upgrade](docs/UPGRADE.md), [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md), including the ShortLink tables and routes
- [Checks](docs/CHECKS.md): ShortLink cases A02-T01 to A02-T06 and shared cases S-T01 to S-T10
- [Release checklist](docs/release-checklist.md), [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
