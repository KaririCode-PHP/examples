.PHONY: lint smoke-reference smoke-kariricode smoke-laravel smoke-symfony
lint:
	@find . \( -name vendor -o -name var -o -name storage -o -path './laravel/bootstrap/cache' \) -prune -o -name '*.php' -type f -print0 | xargs -0 -n1 php -l
	@bash -n smoke.sh
	@bash -n pilot.sh

smoke-reference smoke-kariricode smoke-laravel smoke-symfony:
	bash smoke.sh $(patsubst smoke-%,%,$@)
