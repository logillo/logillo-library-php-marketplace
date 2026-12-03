.PHONY: help test lint

help: ## List targets
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-8s\033[0m %s\n", $$1, $$2}'

test: lint ## Unit tests
	@composer install -q
	php tests/run.php

lint: ## Syntax check of every PHP file
	@find src dev tests -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null && echo "lint ok"
