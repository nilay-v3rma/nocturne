#!/bin/sh
# Check security headers and blocked paths on a running site.
# Usage: sh scripts/check-http.sh [https://site]   (add CURL_OPTS=-k for a self-signed certificate)
set -u
site=${1:-https://nocturne.localhost:8443}
case $site in *localhost*) CURL_OPTS=${CURL_OPTS:--k} ;; esac
failed=0
fetch() { curl -sS ${CURL_OPTS:-} -o /dev/null "$@"; }
pass() { printf 'ok    %s\n' "$1"; }
fail() { printf 'FAIL  %s\n' "$1"; failed=1; }

status() { # status <expected regex> <path>
	got=$(fetch -w '%{http_code}' "$site$2")
	echo "$got" | grep -Eqx "$1" && pass "$got $2" || fail "$got $2 (expected $1)"
}
header() { # header <path> <regex>
	echo "$heads" | grep -Eiq "$2" && pass "$1 has $2" || fail "$1 is missing $2"
}
no_header() {
	echo "$heads" | grep -Eiq "$2" && fail "$1 reveals $2" || pass "$1 hides $2"
}

status 200 /
status 200 /wp-login.php
status 200 /wp-content/themes/nocturne-theme/assets/css/theme.css

for path in /wp-config.php /wp-config.php.bak /wp-config-sample.php /.git/config /.env /.htaccess \
	/composer.json /composer.lock /package.json /readme.html /license.txt /xmlrpc.php \
	/wp-admin/install.php /wp-admin/setup-config.php /wp-admin/includes/file.php \
	/wp-includes/version.php /wp-includes/theme-compat/header.php \
	/wp-content/uploads/evil.php /wp-content/uploads/evil.phtml /wp-content/uploads/2026/a.php7 \
	/wp-content/plugins/nocturne-core/nocturne-core.php /wp-content/plugins/two-factor/readme.txt \
	/wp-content/debug.log /backup.sql /backup.zip /site.tar.gz /wp-content/uploads/; do
	status '403|404' "$path"
done
status 401 /wp-json/wp/v2/users
status 404 '/?author=1'
code=$(fetch -X POST -w '%{http_code}' "$site/xmlrpc.php"); [ "$code" = 403 ] && pass "POST /xmlrpc.php refused" || fail "POST /xmlrpc.php: $code"
code=$(fetch -X TRACE -w '%{http_code}' "$site/"); [ "$code" != 200 ] && pass "TRACE refused ($code)" || fail "TRACE allowed"

for path in / /wp-login.php /programme/ /wp-includes/css/dist/block-library/style.min.css; do
	heads=$(curl -sS ${CURL_OPTS:-} -o /dev/null -D - "$site$path" | tr -d '\r')
	header "$path" '^x-content-type-options: nosniff$'
	header "$path" '^x-frame-options: SAMEORIGIN$'
	header "$path" '^referrer-policy: strict-origin-when-cross-origin$'
	header "$path" '^permissions-policy: .*camera=\(\)'
	header "$path" '^cross-origin-opener-policy: same-origin$'
	header "$path" '^cross-origin-resource-policy: same-origin$'
	no_header "$path" '^x-powered-by:'
	no_header "$path" '^server: .*[0-9]'
	case $path in *.css) ;; *) header "$path" "^content-security-policy(-report-only)?: .*script-src 'self'.*object-src 'none'" ;; esac
	case $site in *localhost*) ;; *) case $path in *.css) ;; *) header "$path" '^strict-transport-security: ' ;; esac ;; esac
done
curl -sS ${CURL_OPTS:-} "$site/" | grep -Eiq '<meta name="generator"|ver=[0-9]+\.[0-9]' && fail 'home page reveals a version' || pass 'home page hides versions'
[ $failed = 0 ] && echo 'All checks passed.' || { echo 'Some checks failed.'; exit 1; }
