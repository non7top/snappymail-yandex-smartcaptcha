export DOCKER_UID := $(shell id -u)
export DOCKER_GID := $(shell id -g)

.PHONY: test lint

test:
	bash test/run.sh

lint:
	docker compose run --rm lint; rc=$$?; docker compose down; exit $$rc
