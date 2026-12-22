# Changelog

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0.
- Campaign links: creation with a chosen or random alias, link library with filters, editing that keeps the printed address, pause and resume, deletion that keeps the alias reserved.
- QR codes as SVG, and as PNG when GD is available.
- Guarded redirects: suspension, status, expiry, password and the unlock grant's revision are checked on every request; `302` with `no-store, private`.
- Successful-redirect counts by UTC day and referring host, with a CSV export for managers.
- Public abuse reports and operator suspension with a recorded reason and later restore.
