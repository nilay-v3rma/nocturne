#!/bin/sh
# Restore a backup. Replaces the development site's database and adds back its uploads.
# Usage: sh scripts/restore.sh backups/<name>
set -eu
dir=${1:?Usage: sh scripts/restore.sh backups/<name>}
(cd "$dir" && sha256sum -c --quiet SHA256SUMS)
gunzip -c "$dir/database.sql.gz" | docker compose exec -T db sh -c 'MYSQL_PWD=$MARIADB_PASSWORD mariadb -u"$MARIADB_USER" "$MARIADB_DATABASE"'
docker compose exec -T -u www-data wordpress tar -xz -C wp-content < "$dir/uploads.tar.gz"
docker compose run --rm -T cli cache flush
echo "Restored $dir"
