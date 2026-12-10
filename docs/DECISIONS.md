# Decisions

**D1. Docker Compose instead of wp-env.** We also need a mock CRM, mail catcher, TLS and real cron. Apache is the web server because shared hosts commonly use it, so the shipped `.htaccess` is tested directly. The nginx template gets a syntax check only.

**D2. PHP 8.4 runtime, 8.2 minimum.** The brief asks for 8.2+, but 8.2 reaches end of life on 2026-12-31. CI tests both.

**D3. PHPUnit 9.6, not the latest.** WordPress 7.2's test suite depends on `yoast/phpunit-polyfills` ^1.1, which supports PHPUnit up to 9. PHPCompatibilityWP uses 3.0.0-alpha2 because the stable line builds on a 2019 release that predates PHP 8. Alpha3 needs PHPCS 4, which the WordPress standards do not support yet. It is a development-only tool.

**D4. Two Factor plugin instead of custom TOTP.** Authentication code is costly to get wrong. Our code only enforces that it is enabled.

**D5. CRM adapter layer.** Public information on Meritto's inbound lead API is limited. The one specification found dates from 2018-19 and uses a secret key and college ID, not HMAC signatures. A signed webhook alone would therefore not connect to Meritto. Payload and authentication sit behind an adapter so a Meritto one can be added once its current documentation is available.

**D6. Strict CSP on public pages only.** wp-admin and Elementor need inline scripts. The admin gets a separate, looser policy. Elementor requires an explicit opt-in.

**D7. The `festival_editor` role has no Site Editor access.** Site Editor needs `edit_theme_options`, which also grants control over the whole design. Editors change the homepage as a normal page. Colour and template changes are admin tasks.

**D8. Mock CRM exception to the SSRF guard.** The mock CRM has a private Docker address, which the guard blocks by design. A named-host exception works only when `WP_ENVIRONMENT_TYPE` is `local`. Tests will confirm it is ignored in production.

**D9. Outbox table instead of Action Scheduler.** The registration and its delivery job can be saved in one transaction, with no added dependency.

**D10. `ScreeningEvent` and `Movie` structured data.** schema.org has no `ShortFilm` type. `ScreeningEvent` is a subtype of `Event`.

**D11. Seed dates are relative.** The festival starts 60 days after seeding, so the demo always has upcoming screenings.

**D12. UTM values use no cookies.** They are carried in links and form fields, and stored only when someone submits the form.

**D13. Admin Handbook is public but unlinked and `noindex`.** It contains no credentials or site-specific security details.

**D14. No JavaScript build step.** The editor panel is one plain JavaScript file using the libraries WordPress already loads. This replaces the planned `wp-scripts` build, which would have added a large dependency tree for a small file.

**D15. Archives replace hand-made listing pages.** Programme, Schedule, Jury and Dispatches are WordPress archives, so new content appears without anyone editing a page. Creating pages with the same addresses would conflict.

**D16. One field list drives everything.** `Fields::definitions()` supplies storage, REST, sanitising, publishing checks and the editor panel. Adding a field means adding one entry.

**D17. Festival editors keep some core post capabilities.** WordPress checks `edit_posts` and related capabilities before allowing image alt text edits. Publishing core posts is not granted, and the unused Posts menu is hidden.

**D18. Screening times are stored as local wall-clock time.** A 20:00 screening stays at 20:00 even if the site's timezone setting changes.

**D19. Dynamic blocks are PHP only.** WordPress 7.0 added `autoRegister`, which shows PHP-rendered blocks in the editor without JavaScript. This raises the minimum to WordPress 7.0; we state 7.1.

**D20. The programme filters use their own URL names** (`film_genre`, not `nct_genre`). Using the taxonomy's own name would make WordPress switch to a genre page and ignore combined filters.

**D21. Trailers load only when played.** The embed address is rebuilt from the video ID, so nothing else in an editor's link reaches the page.

**D22. Forms post to `admin-post.php` and redirect.** This works without JavaScript. Results are held for five minutes under a random one-use key, so no personal data appears in URLs.

**D23. A duplicate reservation looks successful.** Saying "you have already registered" would let anyone test whether a person is attending.

**D24. Rate limits trust only `REMOTE_ADDR`.** Visitors can forge `X-Forwarded-For`. Behind a proxy, the web server must set the real address.

**D25. The duplicate rule has no time window.** One email can reserve a given screening once, until that registration is deleted.

**D26. The login address stays at `wp-login.php`.** Hiding it adds little when two-factor login is mandatory and lockouts are on, and it breaks easily. The Apache template includes an optional address allow-list instead.

**D27. Lockouts apply per account and address.** A site-wide account lock would let anyone lock an administrator out. Two-factor login covers password guessing spread over many addresses.

**D28. Emailed login codes and application passwords are off.** Emailed codes are only as safe as the mailbox. Application passwords skip two-factor login.

**D29. Anonymous visitors get no REST API at all.** The public pages do not use it. `rest_authentication_errors` is the place to allow a route if that changes.

**D30. Scripts use CSP nonces.** A page cache would repeat one nonce for everyone, so do not cache pages without changing this. Styles allow `unsafe-inline` because blocks write style attributes.

**D31. `nocturne-core` requires the Two Factor plugin.** WordPress then refuses to deactivate it while the festival plugin is active.

**D32. The development site runs the production `.htaccess` and PHP settings,** so the tests exercise what ships.

**D33. The admin policy allows `unsafe-eval`.** WordPress's media library and theme screens compile templates with it. The public and login pages do not allow it. The login page still allows inline scripts.

**D34. No HSTS in development.** It would stop browsers from accepting the local certificate.
