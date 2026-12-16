.PHONY: up down migrate reset export test

COMPOSE = docker compose

up: ## Build the images and start the stack
	$(COMPOSE) up -d --build

down: ## Stop the stack (databases and volumes are kept)
	$(COMPOSE) down

reset: ## Rebuild every instance to an empty Contao
	@bin/reset

migrate export test:
	@echo "make $@: not yet implemented"
