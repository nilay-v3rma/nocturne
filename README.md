# Nocturne

A fictional international short-film festival site, built on WordPress as a portfolio project.

**Status:** milestone 4 of 7. Registration and CRM delivery work; security hardening comes next. See [docs/PLAN.md](docs/PLAN.md).

## Quick start

You need Docker with Compose, and Make.

```sh
make up
```

This also loads the demo content the first time.

Open <https://nocturne.localhost:8443> and accept the local certificate warning. The admin user is `nocturne_admin`; its password is `ADMIN_PASSWORD` in `.env`.

## Commands

| Command | Does |
|---|---|
| `make check` | Coding standards, unit tests, dependency audit |
| `make seed` | Adds any missing demo content |
| `make integration` | Integration tests against real WordPress |
| `make e2e` | Browser tests; needs Node 22 and Google Chrome |
| `make hooks` | Turns on secret scanning before each commit |
| `make down` | Stops the site and keeps its data |
| `make reset` | **Deletes** all local site data |
