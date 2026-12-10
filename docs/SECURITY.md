# Security

How the Nocturne site is protected, and how each protection was checked. Every result below comes from the development site on 10 December 2026. The site has not been deployed, independently reviewed or penetration-tested. See [KNOWN-LIMITATIONS.md](KNOWN-LIMITATIONS.md).

The targets are the OWASP Top 10 (2021) and, where they apply, OWASP ASVS level 2 controls. This is not a claim of ASVS compliance, because no full assessment was done.

## Summary of evidence

| Check | Command | Result |
|---|---|---|
| Coding and security standards (WordPress, VIP, PHP 8.2+) | `make lint` | 0 errors, 0 warnings |
| Unit tests | `make test` | 94 tests, 123 assertions, all passed |
| Integration tests | `make integration` | 67 tests, 191 assertions, all passed |
| Browser tests, including accessibility | `make e2e` | 64 tests, all passed, on a fresh clone |
| Headers and blocked paths | `make headers` | All 70 checks passed |
| PHP and JavaScript dependencies | `make audit`, `npm audit` | No known vulnerabilities |
| Secrets in Git history | gitleaks 8.30.1 | No leaks found |
| ZAP baseline scan | See [below](#zap-baseline-scan) | 0 failures, 9 warnings, 53 passes |
| WPScan, without a token | See [below](#wpscan) | No usernames, backups or database exports found |
| Backup restore | `make restoretest` | Passed: 14 tables and all files matched |

## Threat model

**What matters most:** registrants' personal data, then administrator accounts, the CRM secret, the site's integrity, and its availability.

**Likely attackers:** bots guessing passwords, form spammers, someone using a stolen editor account, and vulnerable plugins. A compromised hosting provider is out of scope.

| ID | STRIDE | Threat | Protection | Checked by |
|---|---|---|---|---|
| T1 | Spoofing | Password guessing | Compulsory two-factor login, lockout, password rules, XML-RPC and application passwords off | `security.spec.ts`, `SecurityTest` |
| T2 | Spoofing | Forged or repeated CRM request | HMAC over timestamp and body, five-minute window, idempotency key | `CrmTest`, mock CRM |
| T3 | Tampering | SQL injection or cross-site scripting | Prepared queries, input allow-lists, escaped output, strict content policy, no `unfiltered_html` for editors | PHPCS, `security.spec.ts`, ZAP |
| T4 | Tampering | Cross-site request forgery | Nonce and permission check on every admin action | `RegistrationTest` |
| T5 | Tampering | Malicious upload | Six file types, no SVG, 5 MB limit, PHP blocked under `wp-content` | `SecurityTest`, `make headers` |
| T6 | Tampering | Spreadsheet formulas in exports | Dangerous cells prefixed | `UrlGuardTest` |
| T7 | Repudiation | Untraceable export or role change | Audit log | `SecurityTest` |
| T8 | Disclosure | Registrations leak | Own tables with no public route, separate permission, no personal data in addresses or logs | `registration.spec.ts`, `security.spec.ts` |
| T9 | Disclosure | Usernames revealed | API closed, author pages and user sitemap off, neutral login messages | `security.spec.ts`, WPScan |
| T10 | Disclosure | Secrets revealed | Read from the server first, encrypted if saved in the admin, never displayed, gitleaks | `CrmTest`, gitleaks |
| T11 | Disclosure | CRM address used to reach internal systems (SSRF) | HTTPS only, private addresses refused, connection pinned to the checked address, no redirects | `UrlGuardTest` |
| T12 | Denial of service | Form flooding | Rate limits, honeypot, time check, four-seat limit, optional Turnstile | `registration.spec.ts` |
| T13 | Denial of service | Slow CRM | Background queue with retries | `CrmTest`, `registration.spec.ts` |
| T14 | Elevation | Editor gains admin powers | Least-privilege role | `RolesTest`, `editor.spec.ts`, `security.spec.ts` |
| T15 | Elevation | Vulnerable dependency | Two plugins, pinned versions, audits | `make audit` |

## OWASP Top 10 (2021)

| Risk | Controls |
|---|---|
| A01 Broken access control | Festival Editor role; permission and nonce checks on every action; API closed to visitors; T4, T8, T14 |
| A02 Cryptographic failures | HTTPS enforced; `Secure`, `HttpOnly`, `SameSite=Lax` cookies; CRM secret encrypted with libsodium; no custom password storage |
| A03 Injection | Prepared queries; allow-listed input; escaped output; content policy that blocks injected scripts; T3, T6 |
| A04 Insecure design | Threat model; seat locking that prevents overselling; neutral duplicate message; rate limits |
| A05 Security misconfiguration | Server templates; Security Health screen; blocked paths; headers; errors hidden |
| A06 Vulnerable components | Component list below; lock files; dependency audits |
| A07 Authentication failures | Two-factor login; lockout; 12-character minimum; eight-hour sessions; neutral errors |
| A08 Integrity failures | Signed webhooks; code editing off; pinned CI actions; no remote scripts unless Turnstile is on |
| A09 Logging failures | Audit log with 180-day retention; no names, emails, passwords or addresses recorded |
| A10 SSRF | URL guard; T11 |

## Controls in detail

### Sign-in

- **Two-factor login** is compulsory for anyone who can edit. Until they set it up, only their profile works. Emailed codes are off.
- **Lockout:** five wrong passwords lock an account for that address for 15 minutes. Twenty wrong passwords lock the address for every account.
- **Messages** are the same whether or not an account exists.
- **The login address is unchanged** (D26). The Apache template can restrict it to your own addresses.

### Content Security Policy

| Area | Scripts | Why |
|---|---|---|
| Public pages | Own files, plus inline scripts with a one-use nonce | Strictest |
| Login | Own files and inline scripts | WordPress prints inline scripts |
| Admin | As login, plus `eval` | The media library needs it (D33) |

Other sites cannot frame any page. Only YouTube and Vimeo can be framed, for trailers. Inline styles are allowed, because blocks write them.

### Headers

PHP sends all the headers for pages. The server templates send them for files. `make headers` checks them.

### Blocked paths

The server refuses configuration files, hidden files, backups, version-revealing files, `xmlrpc.php`, and any PHP file under `wp-content`. `make headers` requests 27 such paths and gets 403 for each.

### Personal data

The site stores a name, email, optional phone number, screening and consent record. It sets no cookies for visitors. Registrations are deleted after 180 days by default. Export and erasure use WordPress's own tools. The design considers India's DPDP Act and the GDPR, but it is not legal advice.

## Third-party components

| Component | Version | Used for | On live site |
|---|---|---|---|
| WordPress | 7.2.0 | The site | Yes |
| Two Factor | 0.17.0 | Two-factor login (D4) | Yes |
| Bodoni Moda, Instrument Sans | Bundled | Fonts, served locally | Yes |
| MariaDB, Caddy, Mailpit, Node | Pinned in `compose.yaml` | Development server | No |
| PHPUnit, PHPCS and rule sets | Locked in `composer.lock` | Testing | No |
| Playwright, axe | Locked in `package-lock.json` | Testing | No |

## Scans

### ZAP baseline scan

ZAP's passive scan visits pages and looks for weaknesses without attacking.

```sh
docker run --rm --network host --add-host nocturne.localhost:127.0.0.1 \
  ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t https://nocturne.localhost:8443 -m 5
```

**The first scan found a real bug.** WordPress was replacing our content policy with its own shorter one on login and admin pages. Fixing that exposed admin screens the policy would have broken, so it was adjusted, and tests now check for both.

The remaining warnings:

| Warning | Assessment |
|---|---|
| No HSTS | Expected: off in development (D34) |
| CSP allows `unsafe-eval` and inline code | Accepted: see [Content Security Policy](#content-security-policy) |
| No anti-CSRF token | False alarm for our forms, which use a WordPress nonce that ZAP does not recognise. WordPress's login and reset forms have none |
| User-controlled attribute | WordPress's `redirect_to` on the login page, which it validates |
| Suspicious comments, timestamps | Ordinary words and numbers in pages and WordPress files |
| Caching and session notices | Informational |

### WPScan

Without an API token, WPScan looks for exposed usernames and files but not known vulnerabilities. It found no usernames, configuration backups or database exports. It could not detect the WordPress version. It did see the theme's version, and that `wp-cron.php` can be reached.

## If something goes wrong

1. **Contain it.** Put the site in maintenance mode or take it offline. Do not delete anything.
2. **Keep evidence.** Copy the files, database and server logs. Note the times.
3. **Shut the attacker out.** Replace the secret keys in `wp-config.php`, which signs everyone out. Change the hosting, database, SMTP and administrator passwords. Change the CRM secret at both ends.
4. **Find the cause.** Check the audit log in **Tools > Security Health**, the server logs, the list of administrators, and recently changed files.
5. **Rebuild.** Reinstall WordPress, plugins and theme from clean copies. Restore the database from before the attack.
6. **Tell people.** If personal data may have leaked, get legal advice at once. Under the GDPR, the deadline to notify the regulator can be 72 hours. India's CERT-In requires some incidents to be reported within six hours.
7. **Learn from it.** Write down what happened and fix the cause.

## Pre-launch checklist

- [ ] `wp-config.php` is based on the production template, with no `CHANGE_ME` left and mode 640 or 600
- [ ] The database user can access only this database
- [ ] HTTPS works, and `http://` redirects to it
- [ ] The server rules and PHP settings from `deploy/` are in place
- [ ] `sh scripts/check-http.sh https://your-site` passes
- [ ] Every administrator and editor has two-factor login and recovery codes
- [ ] Demo registrations and unused accounts are deleted
- [ ] **Tools > Security Health** shows no "Fix now"
- [ ] The content policy is set to `enforce`, with no errors in the browser console
- [ ] Page caching is off, and any proxy passes on visitors' real addresses
- [ ] The cron job runs, and a test reservation reaches the inbox and the CRM
- [ ] Backups run daily, and one has been restored as a test
- [ ] The privacy policy has been reviewed by someone qualified, with real contact details
- [ ] Someone is responsible for updates every week
