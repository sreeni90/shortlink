# Hosting

The starter is built for ordinary shared hosting: PHP, MySQL or MariaDB, files and SMTP. It needs no Redis, queue worker, daemon, Docker or Node on the server.

## Runtime choices

| Service | Setting | Why |
| --- | --- | --- |
| Sessions | `SESSION_DRIVER=file` | Works on one server without extra services. |
| Cache | `CACHE_STORE=file` | Same. |
| Queue | `QUEUE_CONNECTION=sync` | No worker process. Email goes through the outbox instead. |
| Mail | `MAIL_MAILER=smtp`, `MAIL_TIMEOUT=10` | Short timeout so a slow mail server cannot hang a request. |
| Files | `storage/app/private` | Never linked into `public/`; downloads go through a policy check. |

These are also the built-in defaults when no `.env` exists, which is the state of a fresh release ZIP.

## Qualify a host

Before promising support for a provider, test a real account on the same plan:

- Map a subdomain to `public/`. Confirm HTTPS, URL rewriting (`public/.htaccess` for Apache/LiteSpeed) and that hidden files are not served.
- Check the web PHP and the cron PHP versions separately.
- Create a database and a scoped user; confirm InnoDB, utf8mb4 and that migrations run.
- Confirm `storage/` and `bootstrap/cache/` are writable without world-writable permissions.
- Send a test email from **Installation** and check a real mailbox.
- Measure upload and POST size limits and memory. The default upload limit is 5 MB (`config/starter.php`).
- Check whether the panel allows a cron entry and its smallest interval.

## Cron

```text
* * * * * cd /home/account/apps/myapp && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the panel's actual PHP binary and path. If the panel has separate time fields, paste only the part after the five stars.

| Task | With cron | Without cron |
| --- | --- | --- |
| Email retries | Every minute, bounded batches (`deliveries:retry`). | Owners see "Email not sent yet" and can press **Retry**. |
| Expired invitations | Removed daily after 30 days (`invitations:purge`). | Still refused on every request; rows stay until removed. |
| Heartbeat | Recorded every minute (`starter:heartbeat`). | Dashboard and **Installation** say scheduled tasks are not running. |
| Branded domain recheck | Daily (`domains:recheck`): a domain whose TXT record is missing 3 days in a row stops serving. | Verified domains keep serving even if their record is removed. |
| Old CSV import results | Removed after 30 days (`imports:purge`). | Result files stay until removed. |

On a five-minute plan everything still works; retries just happen less often.

## Branded domains

A workspace proves it controls a domain with a DNS TXT record, but the domain also has to reach this installation, and that is a server task:

1. The domain owner points a CNAME (or an A/AAAA record) at the installation's host. Set `SHORTLINK_DOMAIN_TARGET` in `.env` if the CNAME target should be something other than the host in `APP_URL`.
2. Add the domain to the web server so it serves the same `public/` folder: an alias, parked or add-on domain on shared hosting, a `server_name` on nginx, a `ServerAlias` on Apache.
3. Give it a TLS certificate. Branded addresses use `https://` whenever `APP_URL` does. Most panels issue Let's Encrypt certificates for alias domains; Caddy can do it on demand.

Until all three are done, the domain may show as verified on the **Domains** screen while visitors cannot reach it. A branded host serves only `/r/…` and the report form; everything else is `404` there. DNS lookups use PHP's `dns_get_record()`, so the server must be allowed to make DNS queries.

## Never expose the project root

If the panel cannot point the document root at `public/`, use a different plan. Do not move `.env`, `vendor/`, `storage/` or backups into the web root.

## Troubleshooting

| Symptom | First check | Next step |
| --- | --- | --- |
| Home works, other pages 404 | Document root and `public/.htaccess` | Restore the packaged `.htaccess` or ask the host to enable rewriting. |
| 500 after upload | `storage/logs/laravel.log`, PHP version, folder ownership | Fix permissions or missing extensions. Keep debug off. |
| 419 on sign-in | `APP_URL`, HTTPS, session folder writable | Correct the address and storage settings. |
| No styles | `public/build/manifest.json` | Upload the release ZIP's `public/build` folder again. |
| Emails not sent | **Installation** page, SMTP settings, cron | Fix SMTP, then press **Retry** or wait for cron. |
