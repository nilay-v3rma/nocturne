# Nocturne

A fictional international short-film festival site, built on WordPress as a portfolio project. Editors manage films, screenings and news without code. Visitors reserve seats, and each reservation is delivered to a CRM through a signed webhook.

![The Nocturne home page](docs/images/home.jpg)

| Adding a screening | Registrations |
|---|---|
| ![The screening editor](docs/images/add-screening.jpg) | ![The registrations list](docs/images/registrations.jpg) |

## Try it in your browser

**[Open the demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/nilay-v3rma/nocturne/main/playground/blueprint.json)**

Nothing to install. Playground runs a complete copy of the site inside your browser, with the demo content, and it takes about a minute to start. Each visitor gets their own copy, which disappears when the tab is closed.

To try the admin, open `/wp-admin` and sign in:

| | |
|---|---|
| Username | `admin` |
| Password | `password` |
| Two-factor recovery code | `12345678` (works ten times) |

These details are public on purpose and exist only in the demo. Playground differs from a real server in a few ways:

- Security headers and the content policy are not sent, because Playground runs PHP the way WP-CLI does, and the plugin skips headers there.
- Emails are not sent, and the CRM is not connected.
- It uses SQLite instead of MySQL, so the demo adds a small fix for seat reservations ([seed/playground-mu.php](seed/playground-mu.php)). It is never part of the real plugin.

Use the local setup below to see everything.

## Quick start

You need Docker with Compose, and Make.

```sh
make up
```

The first run also loads the demo content. Then open:

| Address | What it is |
|---|---|
| <https://nocturne.localhost:8443> | The site. Accept the local certificate warning |
| <https://nocturne.localhost:8443/wp-admin> | The admin. User `nocturne_admin`; the password is `ADMIN_PASSWORD` in `.env` |
| <http://127.0.0.1:8090> | Mock CRM. Shows leads, and can be made to fail |
| <http://127.0.0.1:8025> | Mailpit. Shows emails the site sends |

The first sign-in asks you to set up two-factor login with an authenticator app.

## How it works

```mermaid
flowchart LR
  V[Visitor] --> W
  E[Editor, with 2FA] --> W
  subgraph W[WordPress]
    T[nocturne-theme<br>design]
    C[nocturne-core<br>content, forms, security]
  end
  W --> D[(Database<br>registrations and queue)]
  D -->|cron, every minute| R[CRM<br>signed webhook]
```

- **`nocturne-core`** (plugin) holds content types, registrations, CRM delivery and security.
- **`nocturne-theme`** (block theme) holds design only, so changing themes loses no content.
- **Two Factor** is the only third-party plugin.

## Commands

| Command | Does |
|---|---|
| `make check` | Coding standards, unit tests, dependency audit |
| `make integration` | Integration tests against real WordPress |
| `make e2e` | Browser and accessibility tests; needs Node 22 and Google Chrome |
| `make headers` | Checks security headers and blocked paths |
| `make lighthouse` | Checks speed, accessibility and SEO budgets |
| `make restoretest` | Makes a backup and proves it restores |
| `make build` | Builds the plugin and theme zips into `dist/` |
| `make seed` | Adds any missing demo content |
| `make hooks` | Turns on secret scanning before each commit |
| `make down` | Stops the site and keeps its data |
| `make reset` | **Deletes** all local site data |

The integration and browser tests need the site running.

## Documentation

| Document | For |
|---|---|
| [Admin Handbook](docs/ADMIN-HANDBOOK.md) | People who run the site |
| [Case study](docs/CASE-STUDY.md) | A one-page overview |
| [Developer guide](docs/DEVELOPER-GUIDE.md) | Extending the code; the webhook format |
| [Security](docs/SECURITY.md) | Threat model, evidence, launch checklist |
| [Deployment](docs/DEPLOYMENT.md) | Putting it on a live server |
| [Known limitations](docs/KNOWN-LIMITATIONS.md) | What is untested or incomplete |
| [Plan](docs/PLAN.md), [Decisions](docs/DECISIONS.md) | How it was designed, and why |
| [Elementor](docs/ELEMENTOR.md) | Adding Elementor later |
| [Video script](docs/VIDEO-SCRIPT.md) | Recording a demo |
| [Credits](docs/CREDITS.md) | Artwork and font licences |

## Licence

The plugin and theme are GPL-2.0-or-later. Font licences are in [Credits](docs/CREDITS.md).
