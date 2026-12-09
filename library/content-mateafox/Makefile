##
##usage :
##-------

PROJECTS := $(patsubst %/package.json,%,$(wildcard library/*/package.json))

clean: ## clean
	set -e; for project in $(PROJECTS); do \
		npm --prefix "$$project" run clean --if-present; \
		rm -rf "$$project/node_modules"; \
	done
	rm -rf node_modules

install: ## install
	set -e; for project in $(PROJECTS); do \
		npm --prefix "$$project" ci; \
	done

# DEFAULT
.DEFAULT_GOAL := help
help:
	@grep -E '(^[a-zA-Z_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[32m%-30s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

##
