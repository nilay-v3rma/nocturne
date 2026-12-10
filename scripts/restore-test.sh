#!/bin/sh
# Prove that a backup restores: load it into a throwaway database and compare it with the live site.
# Usage: sh scripts/restore-test.sh backups/<name>
set -eu
dir=${1:?Usage: sh scripts/restore-test.sh backups/<name>}
(cd "$dir" && sha256sum -c --quiet SHA256SUMS)

docker compose --progress quiet up -d --wait testdb
# Its data is in memory, so stopping it discards the copy.
trap 'docker compose --progress quiet stop testdb' EXIT
gunzip -c "$dir/database.sql.gz" | docker compose exec -T testdb mariadb -utests -ptests tests

# CHECKSUM TABLE reads every row, so this compares content rather than only counts.
# Options and rate limits change by themselves, so they are left out.
list="SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()
	AND table_name NOT LIKE '%options' AND table_name NOT LIKE '%rate_limits' ORDER BY 1"
live() { docker compose exec -T db sh -c 'MYSQL_PWD=$MARIADB_PASSWORD mariadb -N -u"$MARIADB_USER" "$MARIADB_DATABASE"'; }
copy() { docker compose exec -T testdb mariadb -N -utests -ptests tests; }
# Output starts with the database name, which differs.
checksum() { sed 's/.*/CHECKSUM TABLE `&`;/' | "$1" | sed 's/^[^.]*\.//'; }

a=$(echo "$list" | live | checksum live)
b=$(echo "$list" | copy | checksum copy)
if [ -z "$a" ] || [ "$a" != "$b" ]; then
	echo 'The restored database does not match the live site.' >&2
	exit 1
fi

files=$(tar -tzf "$dir/uploads.tar.gz" | grep -vc '/$')
now=$(docker compose exec -T wordpress find wp-content/uploads -type f | wc -l)
if [ "$files" != "$now" ]; then
	echo "Uploads differ: $files in the backup, $now on the site." >&2
	exit 1
fi
echo "Restore test passed: $(echo "$a" | wc -l) tables and $files files match."
