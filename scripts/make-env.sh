#!/bin/sh
# Create .env with random local passwords, unless it already exists.
set -eu
[ -f .env ] && exit 0
rand() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }
umask 077
printf 'DB_PASSWORD=%s\nADMIN_PASSWORD=%s\n' "$(rand)" "$(rand)" > .env
echo "Created .env with random local passwords."
