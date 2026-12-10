# Module write targets (CREATE/UPDATE)

This application exposes real ARP `CrudHost` writes over MariaDB through a small
application service. Writes use only public ARP APIs: the observed CDS catalog,
`CrudHost`, `MariaDbRecordReader` and `MariaDbRecordWriter`. No SQL adapter,
validation rule or ARP internal class is copied into this repository.

CREATE and UPDATE are supported. DELETE, HTTP endpoints, authentication prompts
and overwrite-confirmation flows are intentionally out of scope.

## Declaration

An installed and enabled module may declare write-only projections and write
targets under `arp.write`:

```yaml
arp:
  write:
    projections:
      - cds/projection-write.yaml
    targets:
      - id: demo.items
        projection: demo.items.write
        fields:
          - id
          - code
          - rating
        operations:
          CREATE:
            - id
            - code
            - rating
          UPDATE:
            - rating
        defaultLimit: 2
        maxLimit: 10
```

`arp.write.projections` reference safe relative paths inside the module. They are
added only to the write catalog; the read catalogs never publish them.
`arp.write.targets` reference an observed entity through a write projection.

Rules:

- `targets` is a list; each target ID is unique across active modules.
- `id` and `projection` use a dotted identifier restricted to 128 characters.
- `fields` must exactly match the fields exposed by the projection.
- `operations` is a non-empty map whose keys are `CREATE` and/or `UPDATE`.
- Each operation lists the fields writable for that operation. They must be
  declared fields and must not repeat. `CREATE` may include the primary key;
  `UPDATE` must not change it. ARP enforces primary-key immutability.
- The projection must expose every declared operation.
- Limits follow the read-target rules: positive integers, `defaultLimit` not
  greater than `maxLimit`, and `maxLimit` not greater than 100. They are kept so
  `CrudHost` can validate the shared target registration.
- `DELETE` is rejected both at manifest validation and at the target.

Only modules returned by `ModuleManager::loadOrder()` contribute targets. The
declared operations are the sole source of write permissions for each target.

## Demo module

`modules/items` adds `cds/projection-write.yaml` (`demo.items.write`) and declares
the `demo.items` write target. `CREATE` accepts `id`, `code` and `rating`;
`UPDATE` accepts only `rating`. The projection deliberately omits `DELETE` and
does not include `LIST`/`GET`, while the read projection remains unchanged.

```bash
docker compose exec app php bin/console modules:install items
docker compose exec app php bin/console modules:enable items
```

## CLI

`modules:write` accepts one JSON request as its single argument and prints the
original `CrudHost` response.

```bash
docker compose exec app php bin/console modules:write \
  '{"target":"demo.items","operation":"CREATE","inputs":{"values":{"id":"9007199254740995","code":"IT-NEW-01","rating":"4"}}}'

docker compose exec app php bin/console modules:write \
  '{"target":"demo.items","operation":"UPDATE","inputs":{"key":{"components":[{"field":"id","type":"INTEGER","value":"9007199254740995"}]},"changes":{"rating":"6"},"baseline":{"rating":"4"}}}'
```

A successful CREATE returns the exact key components. A successful UPDATE returns
`changed`. Rejected operations return ARP diagnostics with a stable code such as
`UNAVAILABLE`, `INVALID_VALUE`, `REQUIRED_VALUE`, `INPUT_SHAPE` or
`CONSTRAINT_REJECTED`.

UPDATE requires a `baseline` for every changed field. If the stored row no longer
matches the baseline, ARP returns a `conflict` result with `CONCURRENT_CHANGE` and
per-field `original`, `actual` and `proposed` values. It does not overwrite the
concurrent change. Independent changes made by other writers are preserved
because the writer only updates the changed columns.

Integer values are decimal strings in requests and responses, preserving exact
64-bit keys. No float conversion is performed.

## Service API

- `ModuleManager::writeService()` returns a cached `ModuleWriteService` for the
  current installed and enabled module state.
- `ModuleManager::write(string $request): array` invokes the cached service.
- `ModuleManager::writeTargets()` returns the active write registrations.
- The cache is cleared when a module is installed, enabled or disabled.

`ModuleWriteService` builds the write catalog with `ReadResolver` in write mode,
validates targets against their projections, composes a single `CrudHost`, and
uses a fresh non-persistent PDO factory for each reader and writer. The policy
rechecks the owning module against `app_modules` on every authorization decision,
so a service reference obtained before `modules:disable` can no longer write.

## Policy and failure behaviour

`DemoWritePolicy` is a deliberately small local policy. It allows only the
`demo-local` identity and `local-write/1` policy revision, only the operations
declared by the target, and only while the owning module is installed and
enabled. It also permits an internal `GET` decision so ARP can disclose UPDATE
conflicts; top-level LIST/GET remain unavailable through the write service because
the registration does not declare them.

If the observed catalog cannot be built, the service hands `CrudHost` a failed
`ReadCatalog` carrying ARP diagnostics. It never falls back to static CDS
snapshots. Rejected operations do not write data or schema, and UPDATE conflicts
leave the database untouched.

## Files

- `src/Modules/ModuleWriteService.php`
- `src/Modules/DemoWritePolicy.php`
- `src/Modules/ModuleObservedCdsCatalog.php`
- `src/Modules/ModuleManager.php`
- `bin/console`
- `modules/items/cds/projection-write.yaml`
- `modules/items/module.yaml`
- `tests/Integration/ModuleWriteIntegrationTest.php`
- `tests/Unit/DemoWritePolicyTest.php`
