# Developer guide

For developers maintaining or extending the site. Start with the [README](../README.md) to run it. [DECISIONS.md](DECISIONS.md) explains why things are the way they are.

## Code structure

| Path | Holds |
|---|---|
| `wp-content/plugins/nocturne-core` | Content types, registrations, CRM delivery, security |
| `wp-content/themes/nocturne-theme` | Design tokens, templates, patterns, CSS. No business logic |
| `seed/` | Demo content, loaded by WP-CLI |
| `mock-crm/` | Stand-in CRM for development |
| `deploy/` | Production Apache, nginx, PHP and `wp-config.php` templates |
| `tests/e2e/` | Browser tests |

The plugin's classes live in `src/` under the `Nocturne\Core` namespace. Each feature is a class that implements `Module`, whose `register()` method attaches hooks and does nothing else. `Plugin::MODULES` lists them.

| Folder | Holds |
|---|---|
| `Content/` | Post types, fields, publishing checks, archives, seat counts |
| `Blocks/` | Blocks rendered by PHP |
| `Registration/` | Form, validation, spam checks, storage, admin list, CSV |
| `Crm/` | Delivery queue, signing, URL checks, settings |
| `Privacy/` | Export, erasure, retention |
| `Security/` | Headers, login, roles, audit log, Security Health |
| `Admin/`, `Seo/`, `Support/` | Editor panels, metadata, shared helpers |

There is no JavaScript build step. Block themes read CSS and templates directly, so a change shows on reload.

### Versions

Increase `NOCTURNE_VERSION` and the plugin header when you change roles, tables, URLs or JavaScript. The next request then runs `Upgrade`, which updates tables and roles and rebuilds URL rules. Increase the version in the theme's `style.css` when you change its CSS.

## Add a field

Add one entry to `Fields::definitions()`. Storage, REST, sanitising, publishing checks and the editor panel all read from it. The types are `text`, `number`, `select`, `toggle`, `datetime`, `trailer`, `films` and `links`.

To show the field on the site, use it in a block in `Blocks/Blocks.php`.

## Add a content type

1. In `ContentTypes`, add a constant, add it to `TYPES`, and describe the type next to the existing ones.
2. Add its fields to `Fields::definitions()`.
3. In the theme, add `single-{type}.html` and `archive-{type}.html`.
4. Increase `NOCTURNE_VERSION`. Permissions for the new type follow from `TYPES`.

## Hooks

| Hook | Type | Use |
|---|---|---|
| `nocturne_registered` | Action | Runs after a registration is saved. Receives its ID |
| `nocturne_crm_adapter` | Filter | Replace how requests are formatted and signed |
| `nocturne_crm_fields` | Filter | Change the fields sent. Receives the mapped fields and the original lead |
| `nocturne_reserved_seats` | Filter | Change the number of seats counted as taken. Receives the count and the screening ID |
| `nocturne_csp` | Filter | Change the Content Security Policy. Receives the policy and whether this is the admin |
| `nocturne_default_share_image` | Filter | Set the image used when a shared page has none |

## CRM webhook

Saving a registration also adds a row to a queue, in the same database transaction. Cron sends due rows every minute.

```http
POST /leads
Content-Type: application/json
X-Nocturne-Timestamp: 1796911200
X-Nocturne-Signature: v1=<hex>
Idempotency-Key: <uuid>

{"first_name":"Ada","last_name":"Lovelace","email":"ada@example.com","lead_type":"seat","event_name":"Opening Night","seats":2}
```

### What the receiver must do

1. Refuse a timestamp more than five minutes from its own clock.
2. Calculate HMAC-SHA256 of `timestamp + "." + raw body` with the shared secret, as lowercase hex. Compare it with the signature in constant time.
3. Ignore an `Idempotency-Key` it has already processed, and answer 200. Retries reuse the key.
4. Answer 2xx only once the lead is stored.

`mock-crm/server.mjs` is a working example.

### Retries

Network errors, 429 and 5xx are retried after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours. Any other 4xx, or a sixth failure, marks the delivery as failed. An admin can send it again.

### Field mapping

Admins can rename any field, or leave its name empty to stop sending it, in **Settings > Nocturne CRM**. Empty values are not sent.

| Our name | Default name sent | Notes |
|---|---|---|
| `first_name`, `last_name` | Same | The name, split at the first space |
| `email` | `email` | |
| `phone` | `mobile` | |
| `source` | `source` | Always `nocturne-website` |
| `campaign` | `campaign` | Copy of `utm_campaign` |
| `kind` | `lead_type` | `seat` or `newsletter` |
| `screening`, `starts_at` | `event_name`, `event_date` | |
| `seats` | `seats` | |
| `utm_source` and the other four UTM values | Same | Only if the visitor's link to the form carried them |
| `consent_at`, `registered_at` | Same | UTC |

### Connecting another CRM

Implement `Nocturne\Core\Crm\Adapter`, which turns fields into headers and a body, and return it from `nocturne_crm_adapter`.

**Meritto is not supported yet.** Its current API documentation needs an account. The only public specification we found, [from 2018-19](https://support.meritto.com/hc/en-us/article_attachments/6930754974617), was seen only as a search summary. It uses a secret key and college ID rather than signatures, so it would need its own adapter.

## Tests

| Command | Checks |
|---|---|
| `make lint` | WordPress, VIP and PHP 8.2+ coding standards |
| `make test` | Unit tests, without WordPress |
| `make integration` | Integration tests with real WordPress and a throwaway database |
| `make e2e` | Browser tests on the running site |
| `make headers` | Security headers and blocked paths |
| `make lighthouse` | Speed, accessibility and SEO budgets |
| `make restoretest` | That a backup restores |

Browser tests sign in with a temporary account and two-factor secret, which are deleted afterwards. They also clear rate limits, so run them only on a development site.
