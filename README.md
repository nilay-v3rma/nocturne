# Nocturne

A fictional international short-film festival site, built on WordPress as a portfolio project.

**Status:** milestone 1 of 7. The foundation runs; content and design come next. See [docs/PLAN.md](docs/PLAN.md).

## Quick start

You need Docker with Compose, and Make.

```sh
make up
```

Open <https://nocturne.localhost:8443> and accept the local certificate warning. The admin user is `nocturne_admin`; its password is `ADMIN_PASSWORD` in `.env`.

## Commands

| Command | Does |
|---|---|
| `make check` | Coding standards, unit tests, dependency audit |
| `make hooks` | Turns on secret scanning before each commit |
| `make down` | Stops the site and keeps its data |
| `make reset` | **Deletes** all local site data |
