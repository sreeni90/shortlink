# ShortLink

Self-hosted campaign links. Give a campaign a short, editable address and a printable QR code, stop it the moment you need to, and count the redirects that actually happened.

A café prints `/r/lunch` on a flyer. The link opens today's menu PDF. A manager sets it to expire at closing time, swaps the menu before lunch without reprinting anything, and exports the totals at the end of the campaign.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/shortlink/releases/tag/v0.1.0)). Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`).

## What it does

- **New link:** paste an http(s) address, keep the suggested alias, type your own (4 to 40 lowercase letters, digits and dashes) or let it pick one. The exact public address is shown before you save.
- **Protection:** an optional password and an expiry time entered in the workspace's timezone. The password page never shows the destination.
- **Link library:** filter by status, search, edit the destination, copy the address, pause or resume, download the QR code as SVG or PNG. An operator suspension is shown apart from the owner's own status.
- **Results:** successful redirects by UTC day and by referring site, with a CSV export for managers. Only the referrer's host is stored, never its path or query.
- **Abuse review:** anyone can report an alias without following it. Installation operators suspend a link with a reason and can restore it later.
- **Everything from the starter:** accounts, workspaces with roles, invitations, private files, an email outbox, a browser installer and portable backups. It runs on ordinary shared hosting.

### How a link behaves

| State | What a visitor gets |
| --- | --- |
| Enabled | `302` to the destination with `Cache-Control: no-store, private` |
| Password set, not unlocked | A password page (the destination is not shown). Unlocking lasts 30 minutes for the current revision of the link. |
| Paused, deleted or unknown | `404` |
| Expired (at or after `expires_at`) | `410` until someone renews it |
| Suspended by the operator | `410`. Suspension wins over renewal, edits and resuming. |

Redirects are always `302`, never `301`, and never cached, so pausing a campaign also stops QR codes that were already scanned once. Any edit increments the link's revision, which signs out visitors who unlocked an earlier version. Deleted aliases stay reserved.

Password prompts, wrong passwords, HEAD requests and known link-preview bots are not counted as redirects. Five wrong passwords from one address within a minute (or thirty for one link) pause further attempts.

The server never fetches a destination. It refuses other schemes, user names or passwords inside the address, malformed or disguised numeric hosts, and addresses that point back into this installation.

## Who can do what

| Role | Can |
| --- | --- |
| Member | Create links, edit, pause and delete their own links, see results and QR codes for every link in the workspace |
| Manager and owner | Everything above for every link, export redirect counts, plus the starter's workspace settings |
| Operator | Review abuse reports, suspend and restore any link. No other workspace access. |

Anonymous link creation is not possible: links are created by verified workspace members only.

## Demo script

1. Create a link with an expiry and download its QR code.
2. Open the link in a private window and check that the count went up on the link's page.
3. Pause the campaign and scan the QR code again: it now returns "not found".

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/links-360.png" alt="Link library at 360 px with a long alias and address" width="200">
<img src="docs/screenshots/link-360.png" alt="Link details at 360 px" width="200">
<img src="docs/screenshots/password-prompt-360.png" alt="Password prompt for a protected link at 360 px" width="200">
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

Sign in, open your workspace and choose **Links → New link**. Operators find reports under **Abuse review**. The public report form is at `/report`.

Run the tests with `php artisan test` (SQLite by default). The MySQL-family checks, including two processes claiming the same alias at once, run when `DB_*`, `RESTORE_TEST_DB_DATABASE` and `RACE_TEST_DB_DATABASE` point at a MySQL or MariaDB server; CI does this on every push.

## Known limits

- One domain per installation. Branded domains, bulk creation and API keys are planned after ownership verification and per-domain abuse handling.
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
