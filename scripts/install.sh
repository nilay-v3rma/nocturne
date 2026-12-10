#!/bin/sh
# Install and activate WordPress, the plugin and the theme. Safe to re-run.
set -eu
wp() { docker compose --progress quiet run --rm -T cli "$@"; }

# Bind mounts make Docker create these directories as root.
docker compose exec -T -u root wordpress sh -c \
	'chmod 640 wp-config.php && cd wp-content && mkdir -p uploads upgrade && chown www-data:www-data . plugins themes uploads upgrade'

if ! wp core is-installed 2>/dev/null; then
	# Password goes through stdin so it stays out of the process list.
	sed -n 's/^ADMIN_PASSWORD=//p' .env | wp core install \
		--url=https://nocturne.localhost:8443 --title=Nocturne \
		--admin_user=nocturne_admin --admin_email=admin@example.com \
		--skip-email --prompt=admin_password >/dev/null
	wp option update blogdescription "An international short-film festival"
	wp rewrite structure '/%postname%/'
	wp option update timezone_string Asia/Kolkata
	wp option update default_comment_status closed
	wp option update default_ping_status closed
	# WordPress's sample post, page and draft privacy policy.
	wp post delete 1 2 3 --force
	wp plugin delete akismet hello 2>/dev/null || true
	fresh=1
fi

wp plugin is-installed two-factor || wp plugin install two-factor --version=0.17.0
wp plugin activate two-factor
wp plugin activate nocturne-core
wp theme activate nocturne-theme
[ "$(wp option get stylesheet)" = nocturne-theme ] || { echo 'The theme did not activate.' >&2; exit 1; }

if [ "${fresh:-}" = 1 ]; then
	wp eval-file /seed/seed.php
fi
