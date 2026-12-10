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
