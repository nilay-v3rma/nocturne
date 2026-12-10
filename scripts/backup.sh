#!/bin/sh
# Back up the development site's database and uploads to backups/.
set -eu
umask 077
stamp=$(date -u +%Y%m%dT%H%M%SZ)
dir=backups/$stamp
mkdir -p "$dir"
# The password stays inside the container.
docker compose exec -T db sh -c 'MYSQL_PWD=$MARIADB_PASSWORD mariadb-dump --single-transaction --quick -u"$MARIADB_USER" "$MARIADB_DATABASE"' > "$dir/database.sql"
# A dump that fails part-way must not look complete.
if ! tail -n 1 "$dir/database.sql" | grep -q 'Dump completed'; then
	echo 'The database dump is incomplete.' >&2
	exit 1
fi
gzip "$dir/database.sql"
docker compose exec -T -u www-data wordpress tar -cz -C wp-content uploads > "$dir/uploads.tar.gz"
(cd "$dir" && sha256sum database.sql.gz uploads.tar.gz > SHA256SUMS)
echo "$dir"
