# Nocturne: build plan

Nocturne is a fictional short-film festival site built as a WordPress portfolio project. This plan covers the architecture, threat model and milestones. The reasoning behind each choice is in [DECISIONS.md](DECISIONS.md), referenced below as D1, D2 and so on.

This is the plan as approved. All seven milestones are complete; where the result differs, [DECISIONS.md](DECISIONS.md) explains why.

## 1. Architecture

```mermaid
flowchart LR
  V[Visitor] -->|HTTPS| P[Caddy: TLS<br>dev only]
  E[Editor / Admin] -->|HTTPS + 2FA| P
  P --> W[WordPress + Apache]
  subgraph W[WordPress 7.2 on Apache]
    T[nocturne-theme<br>presentation]
    C[nocturne-core<br>content, logic, security]
  end
  W --> D[(MariaDB)]
  K[cron container] -->|every minute| W
  W -->|signed HTTPS| M[mock CRM<br>dev only]
  W -->|SMTP| S[Mailpit<br>dev only]
```

- **`nocturne-core` (plugin)** owns content types, registrations, the CRM integration and security. Content survives a theme switch.
- **`nocturne-theme` (block theme)** owns design tokens, templates, patterns and CSS. It contains no business logic.
- **The mock CRM and Mailpit** are development services. They never enter `dist/`.

### Pinned versions

| Component | Version | Note |
|---|---|---|
| WordPress | 7.2 (`wordpress:7.2.0-php8.4-apache`) | Latest stable on 2026-12-10 |
| PHP | 8.4 runtime, 8.2 minimum | PHP 8.2 reaches end of life on 2026-12-31 (D2) |
| MariaDB | 10.11 LTS | Pinned at 10.11.20 |
| PHPUnit | 9.6 | Limit set by the WordPress 7.2 test suite (D3) |
| PHPCS | 3.13 + WPCS 3.4.1 + VIPCS 3.1.0 | Both standards require PHPCS 3 |
| Playwright / axe / Lighthouse CI | 1.65.2 / 4.14.1 / 0.17.0 | Development only |

### Plugins

| Plugin | Why |
|---|---|
| `nocturne-core` | Custom code for this project |
| Two Factor 0.17.0 | Established TOTP plugin, safer than writing our own. `nocturne-core` makes it mandatory for admins and editors (D4) |

There are no other plugins. Elementor Free is installed only for a compatibility test.

## 2. Content model

| Type | Key fields | Taxonomies |
|---|---|---|
| `nct_film` | director, runtime, language, year, rating, trailer URL; synopsis is the content, poster is the featured image | `nct_genre`, `nct_section` (competition), `nct_country` |
| `nct_screening` | start time, venue, linked films, capacity, registration open/closed | none |
| `nct_person` | role, country, links; bio is the content, photo is the featured image | none |
| `nct_dispatch` | pinned flag | `nct_topic` |

- **Screening to film:** one meta row per linked film, so a film page can look up its screenings directly.
- **Ticket status:** Open, Few left and Sold out are calculated from capacity. Editors only open or close registration.
- **Programme filters:** a plain GET form and taxonomy links. They work without JavaScript.
- **Editing:** fields appear as labelled panels in the block editor sidebar.
- **Homepage:** an ordinary page made of patterns, so editors can change it without Site Editor access (D7).

Custom tables:

| Table | Holds |
|---|---|
| `nct_registrations` | Name, email, optional phone, screening, seats, consent time, policy version, UTM values |
| `nct_outbox` | CRM deliveries: status, attempts, next attempt time, last error |
| `nct_rate_limits` | Counters keyed by hashed IP, email or username |
| `nct_audit_log` | Security events with minimal personal data |

## 3. Registration and CRM flow

1. The form posts to `admin-post.php` and redirects afterwards. It works without JavaScript.
2. The handler checks method, content type, nonce, honeypot, signed time-trap and rate limit, then validates every field against an allow-list.
3. A per-screening database lock covers the capacity check and the write, so simultaneous requests cannot oversell seats.
4. The registration and its outbox row are saved in one transaction. A unique key blocks duplicates.
5. The visitor sees a confirmation immediately. Duplicates get the same neutral message, so the form does not reveal who has registered.
6. Cron claims due outbox rows and sends them. Each request carries an HMAC-SHA256 signature, timestamp and idempotency key.
7. Network errors, 429 and 5xx are retried after 1 min, 5 min, 30 min, 2 h and 12 h. Other 4xx responses, or a sixth failure, become dead letters that admins can retry.

**Meritto fit (D5).** Field names and authentication sit behind an adapter. This project ships and tests the signed-webhook adapter. Meritto's real inbound API needs account-specific credentials and documentation, so compatibility with it will not be claimed.

## 4. File tree

```
├── Makefile, compose.yaml, .env.example
├── composer.json, package.json, phpcs.xml.dist, phpunit.xml.dist, playwright.config.ts
├── .github/workflows/ci.yml
├── wp-content/
│   ├── plugins/nocturne-core/
│   │   ├── nocturne-core.php, uninstall.php
│   │   ├── src/
│   │   │   ├── Content/        post types, taxonomies, meta, admin columns
│   │   │   ├── Blocks/         dynamic blocks and bindings source
│   │   │   ├── Registration/   form handler, validator, repository, admin, CSV
│   │   │   ├── Crm/            outbox, dispatcher, signer, URL guard, adapters
│   │   │   ├── Privacy/        exporter, eraser, retention
│   │   │   ├── Security/       headers, login, roles, REST, audit log, health
│   │   │   └── Seo/            metadata, JSON-LD
│   │   ├── assets/             editor panels (plain JavaScript, D14)
│   │   └── tests/              unit/ and integration/
│   └── themes/nocturne-theme/
│       ├── theme.json, style.css, functions.php
│       └── templates/, parts/, patterns/, styles/, assets/fonts/
├── mock-crm/                   Node, no dependencies, dev only
├── seed/                       WP-CLI seeder and generated artwork
├── tests/e2e/                  Playwright and axe
├── scripts/                    backup, restore, header check, release build
├── deploy/                     Apache, nginx, PHP, wp-config templates
└── docs/
```

## 5. Threat model summary

**Assets, most sensitive first:** registrant personal data, admin accounts, CRM secret, site integrity, availability.

**Trust boundaries:** (1) internet to WordPress, (2) editor to admin, (3) WordPress to database, (4) WordPress to CRM.

**Likely attackers:** automated bots and credential stuffers, form spammers, a compromised editor account, a vulnerable dependency. Compromise of the hosting provider itself is out of scope.

| ID | STRIDE | Threat | Main controls | Verified by |
|---|---|---|---|---|
| T1 | Spoofing | Credential stuffing on login | Mandatory 2FA, lockout, strong passwords, generic errors, XML-RPC off | E2E, curl |
| T2 | Spoofing | Forged or replayed CRM requests | HMAC over timestamp and body, 5-minute window, idempotency key | Unit, mock CRM |
| T3 | Tampering | SQL injection or XSS through form or editor input | Prepared queries, allow-list validation, late escaping, strict CSP, no `unfiltered_html` for editors | PHPCS, integration, ZAP |
| T4 | Tampering | CSRF on admin actions and exports | Nonce plus capability check on each action | Integration |
| T5 | Tampering | Malicious upload or PHP execution | Core MIME checks, no SVG, no PHP in uploads, file editing off | curl |
| T6 | Tampering | CSV formula injection in exports | Prefix dangerous cells, including after leading whitespace | Unit |
| T7 | Repudiation | Untraceable export or role change | Append-only audit log, retention limit | Integration |
| T8 | Information disclosure | Registrations leak through REST, search, sitemap or URLs | Separate table with no public route, own capability, no personal data in URLs or logs | E2E, curl |
| T9 | Information disclosure | User enumeration | Block author queries, users endpoint, oEmbed author and user sitemap | curl |
| T10 | Information disclosure | Secret leak through repository, database or UI | Environment first, encrypted fallback, masked UI, gitleaks | gitleaks, unit |
| T11 | Information disclosure | SSRF through the CRM URL | HTTPS only, one allowed host, no redirects, private ranges blocked, connection pinned to the checked IP to stop DNS rebinding | Unit |
| T12 | Denial of service | Form flooding or seat hoarding | Rate limits, honeypot, time-trap, 4-seat cap, optional Turnstile | Integration, E2E |
| T13 | Denial of service | Slow or failing CRM blocks visitors | Asynchronous outbox, short timeout, backoff | Integration, E2E |
| T14 | Elevation | Editor reaches admin functions | `festival_editor` least-privilege role, REST permission callbacks | E2E |
| T15 | Elevation | Vulnerable dependency | Two plugins only, pinned versions, audits in CI | CI, WPScan |

### Accepted risks and constraints

- **wp-admin has a looser CSP than the public site.** WordPress's editor relies on inline scripts. The strict, nonce-based policy applies to public pages (D6).
- **Inline style attributes are allowed.** Core blocks generate them. Inline scripts remain blocked.
- **Elementor conflicts with the strict CSP.** Enabling it needs a documented policy relaxation (D6).
- **Nonces do little for logged-out visitors.** WordPress gives them all the same nonce, so the public form relies on the controls in T12.
- **HSTS preload is hard to undo.** The template starts with a short lifetime. Preload is a documented final step.

## 6. Milestones

| # | Milestone | Done when |
|---|---|---|
| 1 | Foundation | `make up` serves a site with plugin and theme active; lint and CI config run |
| 2 | Content model | All four types can be created from the admin; `make seed` is repeatable |
| 3 | Theme | Every page renders from 320 to 1920 px; axe has no violations on key templates |
| 4 | Registration and CRM | A lead reaches the mock CRM, including after forced 500s; export and erasure work |
| 5 | Hardening | Every control in section 5 is in place; header and path checks pass |
| 6 | Quality gates | Tests, scans and Lighthouse budgets pass, or failures are documented |
| 7 | Handover | Docs complete, `dist/` installs on a clean WordPress, `v1.0.0` tagged |

Milestone 3 also covers the benchmark research. Each milestone ends with a commit and a summary.

## 7. Main delivery risks

| Risk | Response |
|---|---|
| WordPress 7.2 is days old | Fall back to the 7.1 series if a blocker appears |
| Two Factor is tested only up to WordPress 7.1.5 | Login E2E test in milestone 5 before relying on it |
| Strict CSP breaks core blocks | Report-only during milestones 3 and 4, enforced in 5 |
| Lighthouse Performance of 90 on mobile | Two font families, no front-end jQuery, budget checked from milestone 3 |
