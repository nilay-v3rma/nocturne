#!/bin/sh
# Give .env a random local password for each setting that does not have one.
set -eu
umask 077
touch .env
for name in DB_PASSWORD ADMIN_PASSWORD CRM_SECRET; do
	grep -q "^$name=" .env && continue
	printf '%s=%s\n' "$name" "$(od -An -N24 -tx1 /dev/urandom | tr -d ' \n')" >> .env
	echo "Added $name to .env"
done
