# Every PHP and Composer command runs inside Podman containers.
# Never call the host's php or composer binaries.

PHP ?= 8.3
IMAGE := localhost/sendertr-php:$(PHP)
CACHE_VOLUME := sendertr-php-composer-cache

# The checkout is bind-mounted at the same path and used as the working directory.
# When running inside a git worktree, PIPELINE_GIT_COMMON_DIR points at the shared
# .git directory; mount it too so git (and Composer) work inside the container.
GIT_MOUNT := $(if $(PIPELINE_GIT_COMMON_DIR),-v "$(PIPELINE_GIT_COMMON_DIR):$(PIPELINE_GIT_COMMON_DIR)",)
TTY := $(shell [ -t 0 ] && echo -it)

PODMAN_RUN := podman run --rm \
	-v "$(CURDIR):$(CURDIR)" $(GIT_MOUNT) \
	-w "$(CURDIR)"

# Containers that need network access (dependency resolution).
RUN := $(PODMAN_RUN) -v $(CACHE_VOLUME):/composer-cache $(IMAGE)
# Containers that must not touch the network (the test suite).
RUN_OFFLINE := $(PODMAN_RUN) --network=none $(IMAGE)

CS_FIXER_DIR := tools/php-cs-fixer
SPEC_URL := https://docs.sendertr.com/openapi.json
SPEC_VERSION ?= 1.11.0

.PHONY: help image install validate cs cs-fix stan test lowest audit spec-drift ci shell clean

help:
	@echo "Targets (PHP=$(PHP), choose with PHP=8.3|8.4|8.5):"
	@echo "  image       build $(IMAGE)"
	@echo "  install     composer update into vendor/"
	@echo "  validate    composer validate --strict"
	@echo "  cs          PHP-CS-Fixer (PER-CS 2.0) dry run"
	@echo "  cs-fix      PHP-CS-Fixer, applying fixes"
	@echo "  stan        PHPStan level 9 + strict rules"
	@echo "  test        highest dependencies + PHPUnit (offline)"
	@echo "  lowest      lowest dependencies + PHPUnit (offline)"
	@echo "  audit       composer audit"
	@echo "  spec-drift  compare the live OpenAPI spec with resources/openapi/$(SPEC_VERSION).json"
	@echo "  ci          every gate, all PHP versions"
	@echo "  shell       interactive shell in the container"

image:
	podman build --build-arg PHP_VERSION=$(PHP) -t $(IMAGE) -f Containerfile .

install:
	$(RUN) composer update --no-interaction --no-progress

validate:
	$(RUN) composer validate --strict --no-check-lock

cs:
	$(RUN) composer update --no-interaction --no-progress --quiet --working-dir=$(CS_FIXER_DIR)
	$(RUN_OFFLINE) php $(CS_FIXER_DIR)/vendor/bin/php-cs-fixer check --diff --show-progress=none

cs-fix:
	$(RUN) composer update --no-interaction --no-progress --quiet --working-dir=$(CS_FIXER_DIR)
	$(RUN_OFFLINE) php $(CS_FIXER_DIR)/vendor/bin/php-cs-fixer fix --show-progress=none

stan:
	$(RUN_OFFLINE) php vendor/bin/phpstan analyse --no-progress --memory-limit=1G

audit:
	$(RUN) composer audit --no-interaction

# Fails when the live spec differs from the recorded snapshot. Uses only curl
# and sha256sum on the host; no PHP is involved.
spec-drift:
	@mkdir -p .build
	curl -fsSL --retry 3 -o .build/openapi.live.json $(SPEC_URL)
	@expected="$$(cut -d' ' -f1 resources/openapi/$(SPEC_VERSION).json.sha256)"; \
	actual="$$(sha256sum .build/openapi.live.json | cut -d' ' -f1)"; \
	if [ "$$expected" != "$$actual" ]; then \
		echo "Spec drift: $(SPEC_URL) has SHA-256 $$actual, but resources/openapi/$(SPEC_VERSION).json has $$expected."; \
		exit 1; \
	fi; \
	echo "No spec drift: $(SPEC_URL) matches resources/openapi/$(SPEC_VERSION).json ($$actual)."

# One matrix cell: resolve dependencies (with network) into .build/<cell>/,
# leaving the default vendor/ untouched, then run PHPUnit with --network=none.
# $(1) = cell name, $(2) = extra composer update flags.
define run_cell
	rm -rf .build/$(1)
	mkdir -p .build/$(1)
	cp composer.json .build/$(1)/composer.json
	$(RUN) env COMPOSER=.build/$(1)/composer.json COMPOSER_VENDOR_DIR=.build/$(1)/vendor \
		composer update --no-interaction --no-progress $(2)
	$(RUN_OFFLINE) php .build/$(1)/vendor/bin/phpunit \
		--bootstrap .build/$(1)/vendor/autoload.php \
		--cache-directory .build/$(1)/phpunit-cache \
		--exclude-group live \
		--coverage-text --only-summary-for-coverage-text
endef

test:
	$(call run_cell,$(PHP)-highest,)

lowest:
	$(call run_cell,$(PHP)-lowest,--prefer-lowest --prefer-stable)

ci:
	$(MAKE) install
	$(MAKE) validate cs stan audit
	$(MAKE) test PHP=8.3
	$(MAKE) lowest PHP=8.3
	$(MAKE) test PHP=8.4
	$(MAKE) lowest PHP=8.4
	$(MAKE) test PHP=8.5
	$(MAKE) lowest PHP=8.5

shell:
	$(PODMAN_RUN) $(TTY) -v $(CACHE_VOLUME):/composer-cache $(IMAGE) bash

clean:
	rm -rf .build vendor composer.lock $(CS_FIXER_DIR)/vendor $(CS_FIXER_DIR)/composer.lock .phpunit.cache
