# Moving the entry point into the bundle

Until then the sandbox is run as `make -f dev/sandbox/integration/sandbox.mk sandbox <cmd>` from the bundle's root.
To move it, make these three changes on the bundle's branch.

## 1. `Makefile`

Paste the target (recommended over an `-include` of the `.mk`: on a fresh clone the worktree, and so the `.mk`, does
not exist yet, and `make sandbox setup` must work there). Add `sandbox` to `.PHONY`, above the `%:` catch-all:

```make
SANDBOX_DIR = dev/sandbox
SANDBOX_BRANCH = sandbox/main
SANDBOX_CMD = $(word 2,$(MAKECMDGOALS))

sandbox: ## Flare sandbox: make sandbox {setup,remove,up,down,migrate,reset,export}
	@case "$(SANDBOX_CMD)" in \
		setup) \
			if [ -d "$(SANDBOX_DIR)" ]; then \
				echo "Directory $(SANDBOX_DIR) already exists."; \
				exit 1; \
			fi; \
			echo "Fetching latest branches..."; \
			git fetch origin || true; \
			echo "Creating worktree..."; \
			if git show-ref --verify --quiet refs/heads/$(SANDBOX_BRANCH); then \
				git worktree add $(SANDBOX_DIR) $(SANDBOX_BRANCH) || exit 1; \
			else \
				git worktree add -b $(SANDBOX_BRANCH) $(SANDBOX_DIR) origin/$(SANDBOX_BRANCH) || exit 1; \
			fi; \
			grep -qxF "/$(SANDBOX_DIR)/" .git/info/exclude 2>/dev/null \
				|| echo "/$(SANDBOX_DIR)/" >> .git/info/exclude; \
			echo "Sandbox ready! Next: cd $(SANDBOX_DIR), read README.md, then run 'make sandbox up'."; \
			;; \
		remove) \
			if [ ! -d "$(SANDBOX_DIR)" ]; then \
				echo "Directory $(SANDBOX_DIR) does not exist. Nothing to remove."; \
				exit 0; \
			fi; \
			echo "Stopping the stack..."; \
			$(MAKE) -C $(SANDBOX_DIR) down || echo "Could not stop the stack; continuing."; \
			echo "Safely removing the git worktree..."; \
			git worktree remove $(SANDBOX_DIR) && echo "Worktree removed successfully."; \
			;; \
		up|down|migrate|reset|export) \
			if [ ! -d "$(SANDBOX_DIR)" ]; then \
				echo "Directory $(SANDBOX_DIR) does not exist: run 'make sandbox setup' first."; \
				exit 1; \
			fi; \
			$(MAKE) -C $(SANDBOX_DIR) $(SANDBOX_CMD); \
			;; \
		*) \
			echo "Usage: make sandbox <setup|remove|up|down|migrate|reset|export>"; \
			exit 1; \
			;; \
	esac
```

The recipe is the same as in `sandbox.mk`; keep the two in step or drop `sandbox.mk` after the move.

## 2. `.gitignore`

```
/dev/sandbox/
```

## 3. `AGENTS.md`

```md
- `dev/sandbox/` — the local Contao sandbox (worktree of the orphan branch `sandbox/main`, ignored by this repo):
  Contao 4.13, 5.3 and 5.7 side by side with this working copy. Set it up with `make sandbox setup`;
  see `dev/sandbox/README.md`.
```
