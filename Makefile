.NOTPARALLEL:
.PHONY: env up down build logs shell composer-install test stan cs-fix smoke smoke-cart init check

COMPOSE = docker compose
APP = $(COMPOSE) run --rm app

# .env создаётся из образца, ключ куки генерируется случайно.
# Цель нужна, чтобы проект поднимался на чистом клоне репозитория.
env:
	@if [ ! -f .env ]; then \
		cp .env.example .env; \
		key=$$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n'); \
		printf 'COOKIE_VALIDATION_KEY=%s\n' "$$key" >> .env; \
		echo ".env создан"; \
	fi

up: env
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

build: env
	$(COMPOSE) build

logs:
	$(COMPOSE) logs -f

shell: env
	$(COMPOSE) exec app sh

composer-install: env
	$(APP) composer install

test: env
	$(APP) vendor/bin/phpunit

stan: env
	$(APP) vendor/bin/phpstan analyse --memory-limit=512M

cs-fix: env
	$(APP) vendor/bin/php-cs-fixer fix

smoke:
	curl -sS http://localhost:8080/api/v1/health

smoke-cart:
	curl -sS -X POST http://localhost:8080/api/v1/cart/calculation \
		-H 'Content-Type: application/json' \
		-d '{"lines":[{"sku":"WHEY-1KG","quantity":1}],"registered":true,"promo_code":"WINTER10","delivery_type":"standard"}'

init: up composer-install test smoke smoke-cart

check: test stan
