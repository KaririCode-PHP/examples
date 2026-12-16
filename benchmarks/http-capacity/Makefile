.PHONY: lint verify-locks smoke-reference smoke-kariricode smoke-laravel smoke-symfony
lint:
	@find . \( -name vendor -o -name var -o -name storage -o -path './laravel/bootstrap/cache' \) -prune -o -name '*.php' -type f -print0 | xargs -0 -n1 php -l
	@for script in smoke.sh pilot.sh persistent/*.sh; do bash -n "$$script" || exit; done

smoke-reference smoke-kariricode smoke-laravel smoke-symfony:
	bash smoke.sh $(patsubst smoke-%,%,$@)

verify-locks:
	@set -e; for app in kariricode laravel symfony persistent; do \
		composer -d "$$app" validate --no-check-publish --no-interaction; \
		composer -d "$$app" audit --locked --no-interaction; \
	done
