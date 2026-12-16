# Flare sandbox

Three local Contao instances (4.13, 5.3, 5.7) with the working copy of the Flare bundle, rebuilt from YAML fixtures
and mirrored from one lead backend. Lives on the orphan branch `sandbox/main`, checked out at `dev/sandbox/` of the
bundle repository. Design: [superpowers/specs/2026-12-16-sandboxes-design.md](superpowers/specs/2026-12-16-sandboxes-design.md).

Status: under construction; the make targets are stubs.

## Manual setup

From the bundle's root (Docker with Compose v2, `make` and `git` are the only host requirements):

```sh
git worktree add dev/sandbox sandbox/main        # or: git worktree add -b sandbox/main dev/sandbox origin/sandbox/main
echo '/dev/sandbox/' >> .git/info/exclude
make -f dev/sandbox/integration/sandbox.mk sandbox up
```

Subcommands: `setup`, `remove`, `up`, `down`, `migrate`, `reset`, `export`. See [integration/README.md](integration/README.md)
for moving the entry point into the bundle's `Makefile`.

## Backend login inside the dashboard frame

Spike result: the dashboard (`flare-sandbox.localhost`) frames the lead's backend (`contao57.flare-sandbox.localhost`).
The `frameable` middleware (drops `X-Frame-Options` and `Content-Security-Policy` on instance routes) lets the login
page render in the frame, and logging in inside it works: the instances are same-site subdomains, so the default
`SameSite=Lax` session cookies suffice. No fix needed, no `cookie_samesite` change in the instances' `config.yaml`.
Tested in a Chromium-based browser (fresh profile); Firefox is untested.
