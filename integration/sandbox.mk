# Entry point for the Flare sandbox worktree (dev/sandbox, branch sandbox/main).
#
# Standalone, from the bundle's root:  make -f dev/sandbox/integration/sandbox.mk sandbox <cmd>
# Paths are relative to the bundle's root. See integration/README.md for pasting this into the bundle's Makefile.

SANDBOX_DIR = dev/sandbox
SANDBOX_BRANCH = sandbox/main
SANDBOX_CMD = $(word 2,$(MAKECMDGOALS))

.PHONY: sandbox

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

# Swallow the subcommand as a goal, but only standalone: the bundle's Makefile already has a catch-all.
ifeq ($(words $(MAKEFILE_LIST)),1)
%:
	@:
endif
