# Known limitations

- **GitHub Actions has not run.** The repository has no remote yet. The same checks have been run locally instead.
- **Local HTTPS shows a certificate warning.** The development certificate is signed by a local authority browsers do not trust.
- **WordPress cannot call itself in development.** Inside the container, `nocturne.localhost` resolves to the container, so Site Health may report a loopback error. Scheduled tasks are unaffected because a separate container runs them.
- **Required fields are checked in the block editor and REST API only.** Publishing through Quick Edit or Bulk Edit skips the check.
- **The film order within a screening cannot be changed by dragging.** Films keep the order in which they were first saved.
- **The demo films have no trailers.** The films are fictional, and real trailers are copyrighted.

## Not verified

- **No live server.** The site has run only in Docker on one computer. HSTS, real email and a real host's backups are untested.
- **nginx.** The template passes a syntax check but has not served the site.
- **WPScan vulnerability lookup.** It needs an API token. The scan ran without one, and found no usernames, backups or database exports.
- **Assistive technology.** Automated checks pass, but nobody has tested the site with a screen reader.
- **Meritto.** The webhook has been tested only with the included mock CRM.
- **Independent security review.** The tests and scans were run by the site's author, and the ZAP scan is the passive baseline rather than an attack test.
- **Elementor.** Installing Elementor Free does not break the site, but building pages with it is untested. See [ELEMENTOR.md](ELEMENTOR.md).

## Security trade-offs

- **The admin content policy is loose.** WordPress needs inline scripts and `eval` there. Public pages allow neither.
- **Public pages cannot be page-cached** as they are. Each one carries a new script nonce.
- **The REST API is closed to anonymous visitors.** Other sites cannot show embedded previews of these pages, and some plugins may need a route opened.
- **Sign-in sessions last eight hours** and do not end sooner when idle.
- **Passwords are not checked against lists of leaked ones.**
- **The audit log is in the same database as the site.** Someone with full database access could change it.
- **Email failure reveals an account.** If the server cannot send a password reset, WordPress shows an error only for accounts that exist.
- **Turnstile has not been tested against Cloudflare.** It needs an account.

## Behaviour to know about

- **UTM values are captured only from links that lead straight to a page with a form.** Keeping them between pages would need cookies.
- **Phone numbers starting with + have an apostrophe added in CSV exports,** to stop spreadsheets from running them as formulas.
- **Local HTTPS differs from production.** The development site sends no HSTS header.
