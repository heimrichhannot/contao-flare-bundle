.PHONY: up down migrate reset export test

COMPOSE = docker compose

up: ## Build the images and start the stack
	@'$(CURDIR)/bin/dashboard-config'
	$(COMPOSE) up -d --build

down: ## Stop the stack (databases and volumes are kept)
	$(COMPOSE) down

test: ## Run the bundle's PHPUnit tests (PHP 8.2, in the tools container) and the dashboard's node tests
	$(COMPOSE) run --rm --build tools composer install --no-interaction --no-progress --prefer-dist
	$(COMPOSE) run --rm tools vendor/bin/phpunit
	docker run --rm -v '$(CURDIR)/dashboard:/d' -w /d node:22-alpine node --test

reset: ## Rebuild every instance to an empty Contao
	@bin/reset

export: ## Export the lead's synced tables to fixtures/custom/export (it then replaces fixtures/default for them)
	@. ./.env && docker compose exec -T $$SANDBOX_LEAD php vendor/bin/contao-console sandbox:export --no-interaction

migrate: ## Run contao:migrate on every instance, then push the lead's synced tables to the followers
	@. ./.env && for instance in $$SANDBOX_INSTANCES; do \
		echo "==> $$instance: contao:migrate"; \
		$(COMPOSE) exec -T $$instance php vendor/bin/contao-console contao:migrate --no-interaction || exit 1; \
	done && \
	echo "==> $$SANDBOX_LEAD: sandbox:sync --force" && \
	$(COMPOSE) exec -T $$SANDBOX_LEAD php vendor/bin/contao-console sandbox:sync --force --no-interaction
