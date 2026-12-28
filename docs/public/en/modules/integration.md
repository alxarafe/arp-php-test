# Module integration

The application owns module discovery, installation, activation and database setup.
ARP-PHP supplies dictionary and CDS resolution through its public APIs. Modules are
trusted application code, not a sandbox for untrusted plugins.

## Manifest

The bundled [items manifest](../../../../modules/items/module.yaml) demonstrates all
four optional `arp` properties:

| Property | Purpose |
| --- | --- |
| `dictionaries` | Relative paths to dictionary sources |
| `cds` | Physical, logical and projection sources, plus explicit observations |
| `read` | LIST/GET target registrations |
| `write` | Write-only projections and CREATE/UPDATE target registrations |

Unknown properties are rejected. Only installed and enabled modules contribute to
effective catalogs, in dependency load order. Discovery parses manifests without
executing module code or reading dictionary content. Source paths must stay inside
the module directory; absolute paths, traversal and symbolic links are rejected.

## Catalogs

`ModuleManager::effectiveCatalog()` builds the dictionary catalog through ARP.
`effectiveCds()` resolves declared snapshots; `observedCds()` explicitly observes
MariaDB tables and does not fall back to static physical snapshots. Failed catalog
construction does not publish partial metadata. ARP diagnostics retain their source
information.

Use the [getting-started guide](../getting-started/getting-started.md) to inspect
these catalogs from the CLI. For exact source rules and diagnostic details, see
[dictionaries (Spanish)](../../../module-dictionaries.md),
[declarative CDS (Spanish)](../../../module-cds.md) and
[observed CDS (Spanish)](../../../module-cds-observed.md).

For target registration and policies, see [resource operations](../resources/operations.md).
