# Quality and integration checks

The [CI workflow](../../.github/workflows/ci.yml) starts a Compose stack, waits for
HTTP health, validates Composer configuration and platform requirements, then runs
[`bin/check`](../../bin/check). CI removes its own stack and volumes afterwards.

## Check entry points

| Command (inside the app container) | Purpose |
| --- | --- |
| `composer analyse` | PHPStan static analysis |
| `composer arch:test` | Deptrac dependency checks and negative fixtures |
| `composer cs` | PHP_CodeSniffer style checks |
| `composer test` | PHPUnit unit suite |
| `composer test:integration` | PHPUnit integration suite against MariaDB |

From the repository root with the stack running, `./bin/check` executes these
checks in order. Use an isolated development stack; integration tests modify the
integration database and must not run concurrently or against application data.

## Coverage and existing evidence

- [Unit tests](../../tests/Unit): manifests, discovery, catalogs, policies and database configuration.
- [Integration tests](../../tests/Integration): lifecycle, dictionaries, declared and observed CDS, reads and writes.
- [Lifecycle coverage (Spanish)](../module-lifecycle-tests.md): scenarios, corrected defects and known limitations.
- [Database grants](../database-grants.md): naming and privilege constraints and migration evidence.
- [Read targets](../module-read.md) and [write targets](../module-write.md): integration behavior and limitations.

These references describe coverage and prior findings, not a new test execution or
an assertion of complete ARP contract conformance. Existing evidence paths remain unchanged.
