#!/bin/sh
# Install and activate WordPress, the plugin and the theme. Safe to re-run.
set -eu
wp() { docker compose --progress quiet run --rm -T cli "$@"; }

# Bind mounts make Docker create these directories as root.
docker compose exec -T -u root wordpress sh -c \
	'cd wp-content && mkdir -p uploads upgrade && chown www-data:www-data . plugins themes uploads upgrade'

if ! wp core is-installed 2>/dev/null; then
	# Password goes through stdin so it stays out of the process list.
	sed -n 's/^ADMIN_PASSWORD=//p' .env | wp core install \
		--url=https://nocturne.localhost:8443 --title=Nocturne \
		--admin_user=nocturne_admin --admin_email=admin@example.com \
		--skip-email --prompt=admin_password >/dev/null
	wp option update blogdescription "An international short-film festival"
	wp rewrite structure '/%postname%/'
	wp plugin delete akismet hello 2>/dev/null || true
fi

wp plugin is-installed two-factor || wp plugin install two-factor --version=0.17.0
wp plugin activate nocturne-core two-factor
wp theme activate nocturne-theme
