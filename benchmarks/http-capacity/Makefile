.PHONY: lint smoke-reference smoke-kariricode
lint:
	@find . -path './kariricode/vendor' -prune -o -name '*.php' -type f -print0 | xargs -0 -n1 php -l
	@bash -n smoke.sh

smoke-reference:
	bash smoke.sh reference

smoke-kariricode:
	bash smoke.sh kariricode
