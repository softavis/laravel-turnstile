.PHONY: install test analyse style format validate audit coverage check

install:
	composer install

validate:
	composer validate --strict

audit:
	composer audit

test analyse style format coverage check:
	composer $@
