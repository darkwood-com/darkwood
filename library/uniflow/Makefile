##
##usage :
##-------

.PHONY: run

ENV ?= "dev"

NIX=nix develop --extra-experimental-features nix-command --extra-experimental-features flakes --file ./shell.nix
EXEC_PHP        = php -d memory_limit=-1
CONSOLE         = $(EXEC_PHP) bin/console
COMPOSER        = composer
SYMFONY         = symfony

##
##Dev
##-------------

nix: ## Start nix development
	$(NIX)

php-serve: ## Start php server
	(cd public && php -d memory_limit=-1 -S localhost:8016)

php-asset:
	# php -d memory_limit=-1 bin/console importmap:install
	php -d memory_limit=-1 bin/console asset-map:compile

front:
	npm run watch

front-build:
	npm run build

init:
	$(COMPOSER) install --no-scripts
	npm ci --ignore-scripts
	npm run build

install:
	$(CONSOLE) doctrine:migrations:migrate -n

run: php-serve

asset:
	$(CONSOLE) asset-map:compile

cache: ## Reconstruire le cache de production avec PHP 8.6 (Nix)
	APP_ENV=prod APP_DEBUG=0 $(NIX) --command $(CONSOLE) cache:clear --env=prod --no-interaction

##DevOps
##-------------

php-cs-fixer: ## Check and fix coding styles using PHP CS Fixer
	castor --castor-file=tools/castor.php php-cs-fixer

phpstan: ## Execute PHPStan analysis
	castor --castor-file=tools/castor.php phpstan

phpunit: ## Launch PHPUnit test suite
	composer phpunit

rector: ## Instant Upgrades and Automated Refactoring
	@bash ../darkwood-php/src/Darkwood/Component/Navi/tools/rector/check


##
## Upsun
##-------------
upsun-init: ## Initialize Upsun project
	upsun init

upsun-push: ## Push to Upsun
	git push upsun

upsun-ssh: ## SSH into Upsun environment
	upsun ssh

upsun-db-dump: ## Create database dump from Upsun
	upsun db:dump

upsun-redeploy: ## Trigger a redeployment on Upsun
	upsun redeploy

# DEFAULT
.DEFAULT_GOAL := help
help:
	@grep -E '(^[a-zA-Z_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[32m%-30s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

##
