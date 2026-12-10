.DEFAULT_GOAL := help
UIDGID := $(shell id -u):$(shell id -g)
PHP := docker run --rm -u $(UIDGID) -v "$(CURDIR)":/app -w /app --entrypoint php wordpress:cli-3.0.1-php8.4
COMPOSER := docker run --rm -u $(UIDGID) -e COMPOSER_HOME=/tmp/composer -v "$(CURDIR)":/app -w /app composer:2.11.3

.PHONY: help up seed e2e integration down reset wp deps lint fix test audit hooks backup restore restoretest headers lighthouse build check
help: ## List commands
	@grep -hE '^[a-z0-9]+:.*##' $(MAKEFILE_LIST) | sed -E 's/:.*## /\t/' | expand -t 14
up: ## Start and install the site
	@sh scripts/make-env.sh
	docker compose up -d --wait
	@sh scripts/install.sh
	@echo "Site:  https://nocturne.localhost:8443 (self-signed certificate)"
	@echo "Login: nocturne_admin, password is ADMIN_PASSWORD in .env"
seed: ## Add any missing demo content
	docker compose run --rm -T cli eval-file /seed/seed.php
e2e: ## Run browser tests against the running site
	npm ci --silent && npx playwright test
down: ## Stop the site, keeping data
	docker compose down
reset: ## DELETE all local site data
	docker compose down -v
wp: ## Run WP-CLI, e.g. make wp c="post list"
	docker compose run --rm cli $(c)
vendor/autoload.php: composer.lock
	$(COMPOSER) install --no-interaction --no-progress
	@touch $@
deps: vendor/autoload.php ## Install development dependencies
lint: deps ## Check coding and security standards
	$(PHP) -d memory_limit=1G vendor/bin/phpcs
fix: deps ## Fix coding standard issues automatically
	$(PHP) -d memory_limit=1G vendor/bin/phpcbf
test: deps ## Run unit tests
	$(PHP) vendor/bin/phpunit
integration: deps ## Run integration tests (needs make up)
	docker compose --progress quiet run --rm phpunit
	@docker compose --progress quiet rm -sf testdb
audit: deps ## Check dependencies for known vulnerabilities
	$(COMPOSER) audit --locked
hooks: ## Enable the secret-scanning pre-commit hook
	git config core.hooksPath .githooks
backup: ## Back up the database and uploads to backups/
	@sh scripts/backup.sh
restore: ## Restore a backup, e.g. make restore b=backups/NAME
	sh scripts/restore.sh $(b)
restoretest: ## Make a backup and prove it restores
	@sh scripts/restore-test.sh $$(sh scripts/backup.sh)
headers: ## Check security headers and blocked paths
	sh scripts/check-http.sh
lighthouse: ## Check speed, accessibility and SEO budgets
	npx -y @lhci/cli@0.17.0 autorun
build: ## Build the plugin and theme zip files into dist/
	@sh scripts/build.sh
check: lint test audit ## Run all checks
