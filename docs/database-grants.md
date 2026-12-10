# Database names and grants

## Why a write needs a wildcard-free database name

`MariaDbRecordWriter` reuses the reader's physical protection. Before opening
its transaction it checks the session privileges with `information_schema`
queries that compare the schema by literal value:

```sql
SELECT COUNT(*) FROM (
  SELECT GRANTEE FROM information_schema.USER_PRIVILEGES
   WHERE PRIVILEGE_TYPE = 'TRIGGER'
  UNION ALL
  SELECT GRANTEE FROM information_schema.SCHEMA_PRIVILEGES
   WHERE PRIVILEGE_TYPE = 'TRIGGER' AND TABLE_SCHEMA = ?
  UNION ALL
  SELECT GRANTEE FROM information_schema.TABLE_PRIVILEGES
   WHERE PRIVILEGE_TYPE = 'TRIGGER' AND TABLE_SCHEMA = ? AND TABLE_NAME = ?
) grants_trigger WHERE GRANTEE = ?
```

The read path performs the same check for `SELECT` in
`MySqlRecordReaderBase::protect()`. `TABLE_SCHEMA` is bound to the observed
schema name, for example `arp-php-test`.

MariaDB treats `_` and `%` in a `GRANT` database name as pattern wildcards. The
official entrypoint therefore escapes `_` when it grants the application
database:

```sql
-- /usr/local/bin/docker-entrypoint.sh
GRANT ALL ON `${MARIADB_DATABASE//_/\\_}`.* TO '$MARIADB_USER'@'%';
```

For `arp_php_test` MariaDB stores the pattern `arp\_php\_test`, not
`arp_php_test`. Measured on MariaDB 12.3.3:

```text
TABLE_SCHEMA          HEX(TABLE_SCHEMA)
arp\_php\_test        6172705C5F7068705C5F74657374
```

The writer compares `arp_php_test` with `TABLE_SCHEMA = ?`; the escaped row does
not match, so both reads and writes are rejected with `CAPABILITY_UNAVAILABLE`.

Dropping the escape fixes that exact comparison, but turns `_` into a wildcard.
Probing `lit_test`, `litXtest` and `lit-test` on MariaDB 12.3.3 gave:

| Grant | Stored `TABLE_SCHEMA` | Access granted |
| --- | --- | --- |
| `` `lit\_test` `` | `lit\_test` | `lit_test` only |
| `` `lit_test` `` (or `lit_test`) | `lit_test` | `lit_test`, `litXtest`, `lit-test` |
| `` `lit-test` `` | `lit-test` | `lit-test` only |

The unescaped grant is both a wildcard and a broader permission, so it is not a
valid fix for this application. An escaped grant is safe but cannot satisfy
ARP's literal comparison while the name contains `_`.

## Safe rule

Use a database name that is literal in a `GRANT` pattern: no `_` and no `%`.
The supported defaults are:

- application database: `arp-php-test`
- integration database: `arp-php-test-integration`

The entrypoint and `docker/mariadb/init.sh` grant those names with backtick
quoting. Because the names contain no wildcard, `information_schema` stores the
literal name, the writer's exact check succeeds, and no other database matches.

`docker/mariadb/init.sh` refuses to initialize a volume whose `DB_NAME` contains
`_` or `%`, so a fresh volume cannot silently create a wildcard grant.
`Database::integrationName()` derives the integration name from `DB_NAME` and
throws the same rule for tests.

## Resulting permissions (fresh volume)

For the application account `arp@%`:

```sql
GRANT ALL PRIVILEGES ON `arp-php-test`.* TO 'arp'@'%';
GRANT ALL PRIVILEGES ON `arp-php-test-integration`.* TO 'arp'@'%';
```

There is no `*.*` grant beyond `USAGE` and no wildcard pattern. The stored
schemas are:

```text
TABLE_SCHEMA                   HEX(TABLE_SCHEMA)
arp-php-test                   6172702D7068702D74657374
arp-php-test-integration       6172702D7068702D746573742D696E746567726174696F6E
```

Verify with a client in the database container:

```bash
docker compose exec -T db sh -c 'mariadb -uarp -p"$MARIADB_PASSWORD" -e "SHOW GRANTS"'
docker compose exec -T db sh -c 'mariadb -uarp -p"$MARIADB_PASSWORD"' <<'SQL'
SELECT GRANTEE, TABLE_SCHEMA, HEX(TABLE_SCHEMA)
FROM information_schema.SCHEMA_PRIVILEGES
WHERE GRANTEE = "'arp'@'%'"
ORDER BY TABLE_SCHEMA;
SQL
```

The `HEX` values must contain no `5C` (backslash). A stronger check is to create
a look-alike database as root and confirm that the application account cannot
use it:

```bash
docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' <<'SQL'
CREATE DATABASE IF NOT EXISTS arpXphpXtest;
SQL
# Must fail: the application grant is not a wildcard.
docker compose exec -T db sh -c 'mariadb -uarp -p"$MARIADB_PASSWORD"' <<'SQL'
USE arpXphpXtest;
SELECT 1;
SQL
```

## Existing installations

Existing volumes keep their old `arp_php_test` grant until they are migrated;
this change does not modify them. Because no safe `GRANT` can make the writer's
literal check pass for a name containing `_`, migrate the application database
to a wildcard-free name:

1. Back up the application database from the existing container. The container
   environment already provides `MARIADB_DATABASE` and
   `MARIADB_ROOT_PASSWORD`:
   ```bash
   docker compose exec -T db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" \
     --single-transaction --skip-add-drop-table "$MARIADB_DATABASE"' > arp_php_test.sql
   ```
2. Create the literal database and grant it:
   ```bash
   docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' <<'SQL'
   CREATE DATABASE IF NOT EXISTS `arp-php-test`
     CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
   GRANT ALL PRIVILEGES ON `arp-php-test`.* TO 'arp'@'%';
   SQL
   ```
3. Import the backup into the new database:
   ```bash
   docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" arp-php-test' \
     < arp_php_test.sql
   ```
4. Update `.env`:
   ```
   DB_NAME=arp-php-test
   ```
5. Create and grant the integration database:
   ```bash
   docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' <<'SQL'
   CREATE DATABASE IF NOT EXISTS `arp-php-test-integration`
     CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
   GRANT ALL PRIVILEGES ON `arp-php-test-integration`.* TO 'arp'@'%';
   SQL
   ```
6. Recreate the application container so it reads the new `.env`, then run
   `./bin/check`:
   ```bash
   docker compose up -d --force-recreate app
   ./bin/check
   ```
7. After validating the new database, remove the old grants and database. Revoke
   each grant with the exact form used to create it. In particular, revoke any
   manually added unescaped grant on `arp_php_test`, because it is a wildcard.
   `--force` lets the client continue when one of the two forms does not exist:
   ```bash
   docker compose exec -T db sh -c 'mariadb --force -uroot -p"$MARIADB_ROOT_PASSWORD"' <<'SQL'
   REVOKE ALL PRIVILEGES ON `arp_php_test`.* FROM 'arp'@'%';
   REVOKE ALL PRIVILEGES ON `arp\_php\_test`.* FROM 'arp'@'%';
   DROP DATABASE IF EXISTS arp_php_test;
   SQL
   ```
   Keep the backup until the new database has been verified.

For a disposable local stack, `docker compose down -v` followed by
`docker compose up --build -d` recreates both databases with the safe names and
grants. That destroys local data and must not be used when the volume matters.
