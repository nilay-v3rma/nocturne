# Known limitations

- **GitHub Actions has not run.** The repository has no remote yet. The checks have been run locally instead.
- **Local HTTPS shows a certificate warning.** The development certificate is signed by a local authority browsers do not trust.
- **WordPress cannot call itself in development.** Inside the container, `nocturne.localhost` resolves to the container, so Site Health may report a loopback error. Scheduled tasks are unaffected because a separate container runs them.
