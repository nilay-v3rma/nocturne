# Deployment

How to put the site on a live server. Nothing here has been done yet, because it needs a hosting account.

## What you need

- PHP 8.2 or later (8.4 recommended) with the sodium, mbstring and curl extensions
- MySQL 8 or MariaDB 10.11
- Apache with `mod_rewrite`, or nginx
- HTTPS and a cron job
- The two zip files from `sh scripts/build.sh`, in `dist/`

## Typical shared host

1. **Back up** any existing site.
2. **Create a database** and a user that can access only that database.
3. **Install WordPress 7.1 or later** with the host's installer. Use a table prefix other than `wp_`.
4. **Set up `wp-config.php`** from `deploy/wp-config.production.php`. Leave out the `DISALLOW_FILE_MODS` line for now, because it blocks the next step. Set the file's mode to 640 or 600.
5. **Install the plugins and theme** in the admin:
   1. Install and activate Two Factor.
   2. Upload and activate `nocturne-core.zip`.
   3. Upload and activate `nocturne-theme.zip`.
6. **Set up two-factor login** for your account. The site requires it.
7. **Add the server rules.** Save `deploy/apache/htaccess` as `.htaccess` in the WordPress folder. Put the settings from `deploy/php/nocturne.ini` in the host's PHP settings panel.
8. **Set permalinks.** Choose **Settings > Permalinks > Post name**, and save.
9. **Add the cron job**, every minute. If the host's shortest interval is five minutes, use that.

   ```sh
   * * * * * php /path/to/wordpress/wp-cron.php >/dev/null 2>&1
   ```

10. **Add content.** The demo seeder needs WP-CLI. Copy the `seed/` and `docs/` folders to the server, side by side and outside the public folder. From the WordPress folder, run `wp eval-file /path/to/seed/seed.php`, then delete both folders. Without WP-CLI, copy the content from a development site with a migration plugin, then remove the plugin.
11. **Lock the code** by restoring the `DISALLOW_FILE_MODS` line.
12. **Run the [smoke tests](#smoke-tests).**

## Managed WordPress host or sandbox

This covers hosts such as InstaWP. Follow steps 5 to 12 above, with these differences:

- `wp-config.php` is often partly managed. Add the `NOCTURNE_*` and `DISALLOW_*` lines where the host allows.
- nginx hosts ignore `.htaccess`. Ask support to apply the rules in `deploy/nginx/nocturne.conf`, or check which ones they already have.
- **Turn page caching off.** The content policy uses a code that changes on every request, and a cache would repeat it.
- A temporary sandbox is public. Use invented registrations only, and keep the CRM turned off.

## nginx

Use `deploy/nginx/nocturne.conf`. Replace `example.org`, the paths and the PHP socket, then run `nginx -t`. Its syntax has been checked, but it has not served the site.

## Behind a proxy or CDN

Rate limits use the visitor's address. Behind a proxy every visitor would share one, so five wrong passwords by anyone could lock everyone out. Configure Apache `mod_remoteip` or nginx `real_ip` to trust the proxy's addresses.

## CRM

1. Set `NOCTURNE_CRM_URL`, `NOCTURNE_CRM_SECRET` and `NOCTURNE_CRM_ALLOWED_HOST` in `wp-config.php`.
2. In **Settings > Nocturne CRM**, send a test message.
3. Set `NOCTURNE_CRM_ENABLED` to `1`.

## Tighten security gradually

1. **Content policy:** the template starts in `report-only`. Visit every page, look for policy errors in the browser console, then change it to `enforce`.
2. **HSTS:** start with five minutes. After a week, use `max-age=86400`. After a month, use `max-age=31536000; includeSubDomains`, but only if every subdomain uses HTTPS. Add `; preload` last, because it takes months to undo.

## Updates

`DISALLOW_FILE_MODS` blocks updates from the admin, including automatic security updates, so someone must do this. Subscribe to WordPress security releases, and allow time every week.

1. Run the new versions in development: change the versions in `compose.yaml` and `scripts/install.sh`, then run all the tests.
2. Back up the live site.
3. Remove the `DISALLOW_FILE_MODS` line, update from the admin, then put the line back.
4. Run the smoke tests. If they fail, restore the backup.

## Backups

Use the host's daily backups, and keep one copy somewhere else. Back up the database and `wp-content/uploads`, because the code is in Git. Also keep a secure copy of `wp-config.php`.

- **Data you could lose (RPO):** up to 24 hours with daily backups. During the festival, back up the database every hour.
- **Time to restore (RTO):** aim for four hours. This has not been measured on a live host.
- Test a restore every three months. In development, `make restoretest` does this automatically.

Backups contain personal data. Encrypt them, restrict who can read them, and delete old ones. Data erased on the site stays in older backups until they expire.

## Smoke tests

- [ ] `sh scripts/check-http.sh https://your-site` passes.
- [ ] The home page, Programme, one film and the Schedule load with no errors in the browser console.
- [ ] A test reservation arrives in **Registrations**, by email and in the CRM. Delete it afterwards.
- [ ] Signing in asks for a two-factor code.
- [ ] **Tools > Security Health** shows no "Fix now".
- [ ] A Festival Editor account cannot see Plugins or Settings.
