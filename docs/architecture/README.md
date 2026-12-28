# Application architecture

ARP-PHP-Test is a reference consumer of [ARP-PHP](https://github.com/alxarafe/arp-php),
not an engine implementation. The application owns deployment, module lifecycle,
database configuration and access policy; the engine owns dictionary and CDS
resolution and resource execution through its public interfaces.

## Composition and execution

- `bin/console` is the CLI entry point; `public/` exposes the HTTP health check only.
- `src/Application.php` composes `ModuleManager` with the configured database and module directory.
- `ModuleDiscovery` and `ModuleManifest` discover and validate trusted modules without booting them.
- `ModuleManager` and `ModuleStateStore` manage installation, activation and dependency order.
  Installation runs module SQL scripts; MariaDB DDL is not assumed transactional.
- Dictionary, declarative CDS and observed CDS catalogs are composed from active modules.
- `ModuleReadService` delegates to ARP `ListGetHost` and `MariaDbRecordReader`.
- `ModuleWriteService` delegates to ARP `CrudHost`, `MariaDbRecordReader` and `MariaDbRecordWriter`.
  Demo policies and target registrations remain application-owned; they are not production authentication.
- `modules/catalog` and `modules/items` provide concrete module examples.

See [module integration](../public/en/modules/integration.md) and
[resource operations](../public/en/resources/operations.md) for consumer-facing usage.

## Dependency boundaries

[Deptrac configuration](../../deptrac.yaml) permits Core to depend on ARP public APIs
and Symfony; the two module layers may depend on Core and ARP public APIs.
Tests may depend on Core, both module layers, ARP public APIs and PHPUnit.
The configured ARP internal layer covers `Alxarafe\\Arp\\Dictionary\\Internal`;
it is not an allowed dependency. These rules describe the configured static checks,
not a runtime security sandbox or an exhaustive classification of every engine API.

## Dependency and deployment baseline

[composer.json](../../composer.json) declares PHP >=8.6, PDO and PDO MySQL,
ARP-PHP `dev-main`, Symfony Dotenv and YAML ^8.2. The exact engine revision is
recorded in [composer.lock](../../composer.lock). Use `composer install` to reproduce
that revision; changing it is a separate integration task.

[Compose](../../compose.yaml) runs the application and MariaDB 12.3 separately.
The application HTTP port is bound to loopback; the database has no published host port.
The integration database is separate from application data, but shares the database service.
See [database names and grants](../database-grants.md) for the naming and privilege constraints.

For verification, see the [quality index](../qa/README.md).
