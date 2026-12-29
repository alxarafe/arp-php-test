# Resource operations

The application uses public ARP `ListGetHost` and `CrudHost` APIs with MariaDB.
The bundled items module exposes `demo.items` through CLI commands, not HTTP CRUD.
Install and enable it using the [getting-started guide](../getting-started/getting-started.md).

## Read

```bash
docker compose exec app php bin/console modules:read \
  '{"target":"demo.items","operation":"LIST","inputs":{"limit":2}}'
```

LIST and GET use the read projection. Integer keys are decimal strings, preserving
64-bit precision. Continuation cursors require the same service instance; a new CLI
process cannot continue an earlier cursor.

## Write

On a fresh demo database, create a new record and update its rating:

```bash
docker compose exec app php bin/console modules:write \
  '{"target":"demo.items","operation":"CREATE","inputs":{"values":{"id":"9007199254740995","code":"IT-NEW-01","rating":"4"}}}'

docker compose exec app php bin/console modules:write \
  '{"target":"demo.items","operation":"UPDATE","inputs":{"key":{"components":[{"field":"id","type":"INTEGER","value":"9007199254740995"}]},"changes":{"rating":"6"},"baseline":{"rating":"4"}}}'
```

These commands change demo data and are not intended to be repeated unchanged.
UPDATE requires a baseline for each changed field; concurrent changes to those
fields cause a conflict rather than an overwrite. Inspect the JSON response for
success or diagnostics, not only the CLI exit status.

The write projection is separate from the read projection. CREATE accepts `id`,
`code` and `rating`; UPDATE accepts only `rating`. DELETE is unsupported. Local
policies demonstrate access control but are not production authentication.

See the detailed [read guide](../../../module-read.md),
[write guide](../../../module-write.md) and [database grants](../../../database-grants.md).

Module target declarations are adapted to the ARP publication API. ARP checks
projection references, exact field membership and operation subsets. The
application retains module selection, pagination and operation-specific access
policies; publication does not grant authorization.

Observed CDS catalogs use `PhysicalCatalog::fromSources()`. The application selects
module sources and configures observation providers; ARP prepares documents and
checks composition limits. Intake failures retain ARP diagnostics, including
`CDS_READ_LIMIT`. Module file access failures remain application diagnostics.
