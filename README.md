# ARP PHP integration test application

[Español](README_es.md)

[![CI](https://github.com/alxarafe/arp-php-test/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/alxarafe/arp-php-test/actions/workflows/ci.yml)

ARP-PHP-Test is a modular reference application and integration test bed for
[ARP-PHP](https://github.com/alxarafe/arp-php). It demonstrates how an application
consumes public ARP APIs without an application framework or ORM. It is not an
independent ARP implementation or a complete ERP.

## What it demonstrates

- Discovery, installation, activation and deactivation of trusted modules.
- Composition of dictionaries and declarative or observed CDS metadata.
- Real LIST/GET and CREATE/UPDATE operations over MariaDB through the CLI.
- Application-owned database constraints and access policies.

The HTTP interface exposes only `/health`. DELETE is not supported.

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

Stop the stack with `docker compose down`. The database volume is retained.

See the [getting-started guide](docs/public/en/getting-started/getting-started.md) for metadata inspection.

## Development and documentation

This is a development reference, not a production deployment. ARP-PHP is consumed
from `dev-main` with the exact revision pinned in `composer.lock`; installation
uses the lock file rather than resolving the latest engine revision.

Run `./bin/check` with the stack running to execute static analysis, architecture,
style, unit and integration checks. Integration tests modify the dedicated test
database and must not run concurrently or against application data.

See the [public guides](docs/public/README.md), [documentation index](docs/README.md)
and [agent instructions](AGENTS.md). See also [contributing](CONTRIBUTING.md)
and the [changelog](CHANGELOG.md).

## License

[Apache License 2.0](LICENSE).
