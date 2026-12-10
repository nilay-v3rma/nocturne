# Known limitations

- **GitHub Actions has not run.** The repository has no remote yet. The checks have been run locally instead.
- **Local HTTPS shows a certificate warning.** The development certificate is signed by a local authority browsers do not trust.
- **WordPress cannot call itself in development.** Inside the container, `nocturne.localhost` resolves to the container, so Site Health may report a loopback error. Scheduled tasks are unaffected because a separate container runs them.
- **Required fields are checked in the block editor and REST API only.** Publishing through Quick Edit or Bulk Edit skips the check.
- **The film order within a screening cannot be changed by dragging.** Films keep the order in which they were first saved.
- **The demo films have no trailers.** The films are fictional, and real trailers are copyrighted.
