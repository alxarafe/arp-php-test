# Module read targets (LIST/GET)

This application exposes real ARP `ListGetHost` reads over MariaDB through a
small application service. Reads use only public ARP APIs: the observed CDS
catalog, `ListGetHost` and `MariaDbRecordReader`. No SQL adapter or ARP internal
class is copied into this repository.

## Declaration

An installed and enabled module may declare read targets under `arp.read`:

```yaml
arp:
  read:
    targets:
      - id: demo.items
        projection: demo.items.public
        fields:
          - id
          - code
          - rating
        operations:
          - LIST
          - GET
        defaultLimit: 2
        maxLimit: 10
```

Rules:

- `targets` is a non-empty list inside the module manifest.
- `id` and `projection` use a dotted identifier restricted to 128 characters.
- Target IDs are unique across active modules.
- `fields` must exactly match the fields exposed by the projection.
- `operations` may contain only `LIST` and `GET`; at least one is required.
- The projection must expose every declared operation.
- Limits are positive integers. `defaultLimit` cannot exceed `maxLimit`, and
  `maxLimit` cannot exceed the host cap of 100.

Only modules returned by `ModuleManager::loadOrder()` contribute targets:
installed but disabled modules contribute nothing.

## Demo module

`modules/items` declares the `demo.items` target, installs `demo_items` and
seeds five deterministic rows, including integers above the JavaScript safe
integer range. It has no dependency on the `catalog` module, but both can be
enabled together.

```bash
docker compose exec app php bin/console modules:install items
docker compose exec app php bin/console modules:enable items
```

## CLI

`modules:read` accepts one JSON request as its single argument. The command
prints the original `ListGetHost` response.

```bash
docker compose exec app php bin/console modules:read \
  '{"target":"demo.items","operation":"LIST","inputs":{"limit":2}}'

docker compose exec app php bin/console modules:read \
  '{"target":"demo.items","operation":"GET","inputs":{"key":{"components":[{"field":"id","type":"INTEGER","value":"9007199254740993"}]}}}'
```

Integer values are represented as decimal strings in the response, preserving
exactness for 64-bit keys. The generated `page.next` cursor is bound to the
`ListGetHost` instance, its catalog generation, the target, the granted fields,
the local identity and the policy revision. A new CLI process creates a new
service instance, so it cannot continue a cursor printed by an earlier command.
Pagination continuation is intended for callers that keep the same
`ModuleReadService` instance.

The CLI JSON shape is the ARP request shape:

- `LIST`: `inputs` accepts `limit` and the optional `continuation` returned by a
  previous page.
- `GET`: `inputs.key` contains one component per identity key. `demo.items` uses
  the `id` component.
- Unknown request properties are rejected by ARP.

## Service API

- `ModuleManager::readService()` returns a cached `ModuleReadService` for the
  current installed and enabled module state.
- `ModuleManager::read(string $request): array` invokes the cached service.
- `ModuleManager::readTargets()` returns the active target registrations.
- The cache is cleared when a module is installed, enabled or disabled.

`ModuleReadService` validates targets against the effective projection, creates
one `ListGetHost`, and reuses it so cursors remain valid within that service.
The database connection is opened through a fresh non-persistent PDO factory for
each read.

## Policy and failure behaviour

`DemoReadPolicy` is a deliberately small local policy. It allows only the
`demo-local` identity and `local-demo/1` policy revision, and only operations
declared by the target. It is not production authentication or authorization.

If the observed catalog cannot be built, the service hands `ListGetHost` a
failed `ReadCatalog` carrying ARP diagnostics. It never falls back to static CDS
snapshots and never exposes a partial catalog. Reads do not write data or
schema, and a declared static physical snapshot is not used as an observation
fallback.

## Files

- `src/Modules/ModuleReadService.php`
- `src/Modules/DemoReadPolicy.php`
- `src/Modules/FailedReadCatalog.php`
- `src/Modules/ModuleObservedCdsCatalog.php`
- `src/Modules/ModuleManager.php`
- `bin/console`
- `modules/items/`
- `tests/Integration/ModuleReadIntegrationTest.php`
- `tests/Unit/DemoReadPolicyTest.php`
