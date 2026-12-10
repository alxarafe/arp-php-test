#!/bin/sh
set -eu
# The official MariaDB entrypoint invokes this script only on first DB initialization.
# GRANT database names are patterns: "_" and "%" are wildcards unless escaped.
# ARP compares information_schema.TABLE_SCHEMA literally, so escaped patterns do
# not match and unescaped ones grant access to other databases. A wildcard-free
# name is both literal and exact for the app database and its integration twin.
if [ -z "${MARIADB_ROOT_PASSWORD:-}" ] || [ -z "${MARIADB_DATABASE:-}" ] || [ -z "${MARIADB_USER:-}" ]; then
  echo 'MARIADB_ROOT_PASSWORD, MARIADB_DATABASE and MARIADB_USER are required' >&2
  exit 1
fi
case "$MARIADB_DATABASE" in
  *[_%]*)
    echo "MARIADB_DATABASE must not contain GRANT wildcards (_ or %): $MARIADB_DATABASE" >&2
    exit 1
    ;;
esac
integration_database="${MARIADB_DATABASE}-integration"
mariadb --protocol=socket -u root -p"$MARIADB_ROOT_PASSWORD" <<SQL
GRANT ALL PRIVILEGES ON \`$MARIADB_DATABASE\`.* TO '$MARIADB_USER'@'%';
CREATE DATABASE IF NOT EXISTS \`$integration_database\` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
GRANT ALL PRIVILEGES ON \`$integration_database\`.* TO '$MARIADB_USER'@'%';
SQL
