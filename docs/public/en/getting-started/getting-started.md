# Getting started

[Español](../../es/getting-started/getting-started.md)

Use a fresh development checkout of the [reference application](../../../../README.md).

## Requirements and installation

Use Git, Docker with Compose, and curl. The container supplies PHP 8.6,
Composer and the required extensions; MariaDB 12.3 runs in a separate service.
No host PHP installation is needed. The current Composer requirement is PHP >=8.6.

From a fresh checkout:

```bash
git clone https://github.com/alxarafe/arp-php-test.git
cd arp-php-test
cp .env.example .env
docker compose up --build -d
```

Once startup and Composer installation finish, check the service:

```bash
curl --fail http://127.0.0.1:8088/health
```

If startup is not complete, inspect `docker compose logs app` and retry.
The HTTP port is loopback-only; change `APP_PORT` in `.env` if it is occupied.
Do not expose the demo publicly or commit `.env`.

## Basic example

From the same checkout, install and enable the bundled items module, then read
up to two records:

```bash
docker compose exec app php bin/console modules:install items
docker compose exec app php bin/console modules:enable items
docker compose exec app php bin/console modules:read '{"target":"demo.items","operation":"LIST","inputs":{"limit":2}}'
```

## Inspect the module metadata

```bash
docker compose exec app php bin/console modules:list
docker compose exec app php bin/console modules:catalog
docker compose exec app php bin/console modules:cds
docker compose exec app php bin/console modules:cds:observed
```

Stop the stack with `docker compose down`. The database volume is retained.

Next: [module integration](../modules/integration.md) and [resource operations](../resources/operations.md).
