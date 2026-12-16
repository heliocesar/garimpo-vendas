.PHONY: up down build logs shell migrate seed fresh sync-ibge assets key horizon status test

DC ?= docker compose

up:
	$(DC) up -d --build

down:
	$(DC) down

build:
	$(DC) build

logs:
	$(DC) logs -f --tail=150

shell:
	$(DC) exec app bash

key:
	$(DC) exec app php artisan key:generate --force

migrate:
	$(DC) exec app php artisan migrate --force

seed:
	$(DC) exec app php artisan db:seed --force

fresh:
	$(DC) exec app php artisan migrate:fresh --seed --force

sync-ibge:
	$(DC) exec app php artisan geo:sync-ibge

horizon:
	$(DC) exec horizon php artisan horizon:status

assets:
	$(DC) exec app sh -c "if command -v npm >/dev/null 2>&1; then npm install && npm run build; else echo 'Instale o Node no host e rode: npm install && npm run build'; fi"

status:
	$(DC) ps

test:
	$(DC) exec app php artisan test
