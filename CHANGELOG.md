# Changelog

## 0.2.0 (2026-12-23)

- Added API keys. Managers make workspace keys with `links:read` and/or `links:write`; a key is shown once, stored as a SHA-256 fingerprint, revocable, and stops working when its creator is no longer a manager. A REST API lists, reads, creates and deletes links (`/api/v1/links`), with `Idempotency-Key` support and a limit of 60 requests a minute per key.
- Added bulk link creation from a CSV file (up to 500 rows): check the file first, create the rows that pass, and download a result file with each short address or the reason a row was refused.
- Added branded domains. A workspace proves control of a domain with a DNS TXT record before it serves links; verified domains are rechecked daily. A branded host serves only its own links, their password prompts and the report form.
- Added per-domain abuse handling: operators can suspend a whole domain with a reason, which stops all of its links until they restore it.
- Publishing a release now builds the install ZIP and its SHA-256 file and attaches both to the release (`.github/workflows/release.yml`). The README explains how to install v0.1.0, which has no ZIP.
- Updated Laravel to 13.49.
- Upgrade from 0.1.0: replace the files and run `php artisan migrate --force`. Existing links keep their addresses.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0.
- Campaign links: creation with a chosen or random alias, link library with filters, editing that keeps the printed address, pause and resume, deletion that keeps the alias reserved.
- QR codes as SVG, and as PNG when GD is available.
- Guarded redirects: suspension, status, expiry, password and the unlock grant's revision are checked on every request; `302` with `no-store, private`.
- Successful-redirect counts by UTC day and referring host, with a CSV export for managers.
- Public abuse reports and operator suspension with a recorded reason and later restore.
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- Fixed: a field with help text kept only its error message for screen readers; it now announces both.
- Fixed: a wrong current password in the change-password form also showed beside the profile form's password field; each form now keeps its own errors.
- Fixed: the abuse report form marked a too-short description as invalid but showed no message beside it and tied none to it; the message now appears under the box.
