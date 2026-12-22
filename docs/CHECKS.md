# Checks

Results of the ShortLink acceptance cases (A02-T01 to A02-T06), the 0.2.0 feature checks and the shared release cases (S-T01 to S-T10). The starter's own run follows below for reference.

## ShortLink 0.2.0 run of 23 December 2026 (pre-release)

Environment: Laravel 13.49.0, PHP 8.3.6, MariaDB 10.11.14 and SQLite. 218 tests passed on MariaDB with every MySQL-family check enabled; on SQLite 216 passed and 2 were skipped as before. Upgrading a 0.1.0 database on MariaDB with `php artisan migrate` kept existing links on the site's own address; the new migration rolls back and re-applies cleanly.

| Feature | Result | Evidence |
| --- | --- | --- |
| API keys: hashed, shown once, scoped, revocable | Pass | `ApiKeyTest`: the create response is the only place the key appears (`no-store`); the table holds its SHA-256 and an 8-character prefix, never the key; members get 403 on the key screens; a revoked key gets 401 on its next request; a read-only key gets 403 on create and delete, a write-only key 403 on list. |
| API keys: authorization | Pass | `ApiKeyTest`: a key stops working (403) when its creator is demoted to member or removed; another workspace's links return 404 on read and delete and never appear in the list; another workspace's key cannot be revoked (404). |
| API: link rules and rate limits | Pass | `ApiKeyTest`: create uses the same alias, destination, expiry and domain rules as the form (422 with field errors), records the creator and an activity entry, and an `Idempotency-Key` replay returns the first link; delete keeps the alias reserved; the per-key limit answers 429 without slowing another key; 10 failed keys from one address block that address for a minute. Confirmed with curl against `php artisan serve`. |
| Bulk links from CSV | Pass | `BulkImportTest`: "Check the file" reports every row and creates nothing; "Create links" creates the valid rows and reports taken aliases, duplicates within the file, bad addresses, past or malformed expiries, unknown domains and extra cells per row; a repeated upload creates nothing new; whole-file problems (unknown column, no destination column, empty, not UTF-8, too many rows) are shown on the file field; the result file lists every row and neutralizes formulas; colleagues cannot open another member's import, managers can; results are purged after 30 days. |
| Branded domains: ownership check | Pass | `BrandedDomainTest` with a fake resolver: a domain serves nothing until the exact TXT value is published at `_shortlink-challenge.<host>`; a wrong value, a missing record and a failed lookup are refused with different messages; IP addresses, single labels, paths, ports and the site's own host are refused; only one workspace can hold a verified host, also when two verifications race at the unique index; the daily recheck stops a domain after 3 missing records in a row and ignores failed lookups. |
| Branded domains: serving | Pass | `BrandedDomainTest`: a branded host redirects its own links only (other aliases 404), password prompts and unlocking work there, sign-in, dashboard, operator pages and the API are 404 there, a claimed but unverified host serves nothing, links keep working at the site's own address, a branded host cannot be a destination, and a domain in use cannot be removed. |
| Per-domain abuse handling | Pass | `BrandedDomainTest`: an operator suspension stops every link on the domain with 410 on both hosts; the owner cannot remove it, re-verify it or create links on it; the library's Suspended filter shows the links; restoring brings them back; non-operators get 404 on the review routes. |
| S-T08 Long labels, keyboard and 360 px | Pass | Browser pass run locally in headless Chromium: 41 checks (5 guest pages, 26 signed-in pages including Import CSV, an import result, Domains, API keys and Domains review, and 10 forms with bad input, 2 of them new), 0 problems. New screenshots in [docs/screenshots](screenshots/README.md). |

Not tested for real: a DNS TXT lookup against a live domain (the system resolver is a thin wrapper over `dns_get_record()`; every test uses the fake), a branded domain actually routed to a web server with a TLS certificate, and the API from a third-party tool. MySQL 8.4 and PHP 8.4 run in CI.

## ShortLink run of 22 December 2026 (0.1.0, pre-release)

Environment: Laravel 13.48.0, PHP 8.3.6 (CLI, PHP built-in web server), MariaDB 10.11.14 and SQLite. The automated suite (172 tests) passed on MariaDB with every MySQL-family check enabled, including the two-process alias race, the full browser install and the restore into a second database. On SQLite 170 passed and 2 were skipped (the race and the full install need MySQL or MariaDB).

A release ZIP built from commit f5a948e with `scripts/build-release.sh` was installed into an empty MariaDB database through the browser installer: `/install` answered 403 before the secret and 404 after setup, the secret file was removed, `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` returned 404. The owner then created a password-protected link with an expiry in Asia/Kolkata time, the PNG QR code decoded to the public address, the password page did not mention the destination, and after unlocking the visit returned `302` with `no-store, private` and was counted once.

Not run here: MySQL 8.4 and PHP 8.4 (both CI jobs), a real shared-hosting account, real SMTP and a phone scanning a printed code.

| Case | Result | Evidence |
| --- | --- | --- |
| A02-T01 Two links with the same alias | Pass | `LinkCreationTest`: the second claim gets "This alias is already taken" and one row exists. `ConcurrentAliasClaimTest` on MariaDB: two forked processes claim one alias at the same instant; one saves, the other gets the validation error, one row is stored (repeated runs, stable). A claim that loses at the unique index also gets the validation error. |
| A02-T02 Unlock, then change the password | Pass | `GuardedRedirectTest`: after the password change the earlier session shows the prompt again and the old password is refused. Any edit increments the revision and ends earlier unlocks. |
| A02-T03 Visit exactly at `expires_at` | Pass | `GuardedRedirectTest`: one second before is `302`; at the exact instant `410` and the count does not change; renewing brings the link back. |
| A02-T04 Repeated wrong passwords | Pass | `GuardedRedirectTest`: the sixth attempt within a minute from one address gets `429` with no destination in the body and `no-store`; another address can still unlock. A ceiling of 30 wrong attempts per link per minute covers spread-out guessing. |
| A02-T05 Pause after scanning once | Pass | `GuardedRedirectTest`: the first scan is `302` (never `301`) with `Cache-Control: no-store, private`; after pausing the next scan is `404`, also `no-store`. Confirmed with curl against a running server. |
| A02-T06 Suspend, then edit as owner | Pass | `LinkLibraryTest`: the owner can change the destination and expiry and pause, but resuming is refused; the suspension and its reason survive and the address keeps returning `410`. |
| S-T01 Installer without a secret, then after setup | Pass | Starter `InstallerTest` and the release ZIP run above. |
| S-T02 Cross-workspace replay | Pass | `LinkIsolationTest`: replayed show, edit, update, status, delete, QR, export and create requests for another workspace's link return 404 through both workspace addresses; no row, change entry or activity entry changes. Starter `WorkspaceIsolationTest` still passes. |
| S-T03 Member removed with an open screen | Pass | `LinkIsolationTest`: after removal the next save and QR download return 404 and the link is unchanged. Link screens are plain forms; CSV exports stream synchronously, so no queued export can outlive the revocation. |
| S-T04 Hidden fields to raise privileges | Pass | `LinkCreationTest`: posted `status`, `suspended_at`, `revision`, `created_by`, `workspace_id` and `password_hash` are ignored. Members cannot edit, pause or delete a colleague's link (403); only operators reach suspension (404 for others). |
| S-T05 Repeat a successful public request | Pass | A repeated create form (same `creation_key`) returns the first link with one change entry; a repeated report (same `submission_key`) stores one report. Unlocking twice only refreshes the grant. |
| S-T06 SMTP and cron disabled | Pass | ShortLink sends no email and needs no cron: expiry, pause and suspension are evaluated on every request. Starter `MailAndCronOutageTest` still passes. |
| S-T07 Disallowed upload and private path | Pass | ShortLink adds no upload. QR codes are generated, served with a sandboxing CSP and only through a workspace check. Starter `PrivateFilesTest` still passes; the release ZIP run blocked private paths. |
| S-T08 Long labels, keyboard and 360 px | Pass | `LinkInterfaceTest`: library, new link, results, edit, suspended link and abuse review pages, plus the public password, expired, report and thanks pages, have labelled controls, unique ids, a skip link and a viewport, mark the current page and wrap 40-character aliases and 2 KB destinations. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name, a 66-character owner name and long demo content signs in by keyboard, walks 5 guest pages and 17 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 8 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: fields with help text lost the help when they showed an error, password errors showed in both forms on the profile page and the abuse report form showed no message beside an invalid description. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot to a separate account | Pass | `LinkBackupTest` on SQLite and MariaDB: links, password hashes, counts, reports and change entries restore with matching row counts. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first ShortLink release. The ShortLink migration rolls back and re-applies cleanly. |

## Problems found and fixed during these checks

- Wrong-password limits first used the route throttle, whose `429` page lost the `no-store` header and also counted correct passwords. Limits now count wrong passwords only and answer from the controller with `no-store`.
- The visit after unlocking arrives with this site's own password page as referrer. It is now counted as direct, not as a referring site.

## Starter run of 22 December 2026, starter 0.1.0 (pre-release)

Kept from the starter for reference.

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14, MySQL 8.0.46 and SQLite. The automated suite (104 tests) passed on all three, including the full browser install and the restore into a second database.

Not run in this environment, and covered by CI or still open: MySQL 8.4 (CI job), PHP 8.4 (CI job), a real shared-hosting account, a real SMTP server, and a real browser at 360 px.

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | `InstallerTest`: locked page reveals no paths; short secrets ignored; wrong secrets rate-limited after 5 tries; failed database check writes nothing; after setup `/install`, unlock and submit all return 404 even with a new secret. Release ZIP run: `/install` 403 before the secret, 404 after setup, secret file removed, `.env` mode 600. |
| S-T02 Cross-workspace replay | Pass | `WorkspaceIsolationTest`: overlapping slugs; replayed show, settings, activity, export, download, delete, retry and transfer requests return 404; no record, email, activity or delivery change on the target. Operators get 404 on workspaces they do not belong to. |
| S-T03 Member removed with an open Livewire screen | Pass | `MembershipTest`: the next Livewire request fails while rehydrating and the change is not saved; the full page and the CSV export return 404. Exports run synchronously, so no queued export can outlive the revocation. A demoted manager is refused (403) on the next action. |
| S-T04 Hidden fields to raise privileges | Pass | `PrivilegeEscalationTest` and `RegistrationTest`: `is_operator`, `email_verified_at`, `current_workspace_id`, `owner_user_id` and `slug` are ignored; the owner role cannot be granted by invitation or role change; the locked Livewire workspace id cannot be changed. |
| S-T05 Repeat a successful public request | Pass for the starter's flows | Accepting an invitation twice creates one membership and one activity entry; each email has a unique outbox key and a sent email is not retried. The starter has no public business form; products that add one (forms, bookings, payments) must add an idempotency key and their own test. |
| S-T06 SMTP and cron disabled | Pass | `MailAndCronOutageTest`: invitations are saved when SMTP fails; the members page shows "Email not sent yet" with a Retry button; the dashboard counts waiting emails and says scheduled tasks are not running; expiry is enforced on every request without cron; retries stop after the configured limit. |
| S-T07 Disallowed upload and private path | Pass | `PrivateFilesTest`: PHP, HTML, SVG, a PHP file renamed to .png, a .txt with a script tag and an oversized PDF are rejected; nothing is written to disk. `/storage/...` paths return 404; guests are sent to sign in and non-members get 404; quarantined files are not served. Release ZIP run: `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 404. |
| S-T08 Long labels, keyboard and 360 px | Partly verified | `InterfaceTest`: every page has a skip link, a main landmark and a viewport; every control has a label; errors use `role="alert"`, `aria-invalid` and `aria-describedby`; the mobile menu is a native disclosure that works by keyboard without scripts; long names wrap. Covered since by the browser pass in the S-T08 row above. |
| S-T09 Restore a snapshot to a separate account | Pass | `BackupRestoreTest` on SQLite, MariaDB and MySQL: sign-in hash, encrypted invitation token, file bytes and every table's row count match. Release ZIP drill: backup with a password, restore into a fresh extraction and an empty MariaDB database, `/install` stays closed, owner signs in and opens the private file. Total drill time 4.4 s, restore step 0.2 s. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first release, so there is no earlier version to upgrade from. Migrations were rolled back and re-applied on MariaDB without errors. The procedure is in `docs/UPGRADE.md`. |

### Starter problems found and fixed

- The installer's empty-database check could see tables from other databases on the same MySQL or MariaDB server. It now lists only the target database.
- The release ZIP returned errors before setup because the framework defaults expected a database session store. Defaults are now file sessions and cache, the sync queue and MySQL.
- Source installs could leave version history inside `vendor/` in the ZIP; the release script now removes it.
- A test email sent with the log mailer counted as working email. It no longer does.

### Generated application

`scripts/new-app.sh ../linkbio "LinkBio"` produced a separate repository that installed its dependencies, built assets, migrated on MariaDB, installed an owner with `starter:install`, passed its copy of the test suite and served the sign-in page and the owner's dashboard.
