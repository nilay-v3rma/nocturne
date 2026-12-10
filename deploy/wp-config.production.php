<?php
/**
 * Production wp-config.php template for Nocturne.
 *
 * Replace every CHANGE_ME. Then set the file mode to 640 (or 600), and if your host
 * allows it, move the file one folder above WordPress.
 *
 * @package Nocturne
 */

// Database. This user needs access to this database only.
define( 'DB_NAME', 'CHANGE_ME' );
define( 'DB_USER', 'CHANGE_ME' );
define( 'DB_PASSWORD', 'CHANGE_ME' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
$table_prefix = 'nctwp_';

// Secret keys. Replace this block with https://api.wordpress.org/secret-key/1.1/salt/
// Changing them later signs everyone out and makes a CRM secret saved in the admin unreadable.
define( 'AUTH_KEY', 'CHANGE_ME' );
define( 'SECURE_AUTH_KEY', 'CHANGE_ME' );
define( 'LOGGED_IN_KEY', 'CHANGE_ME' );
define( 'NONCE_KEY', 'CHANGE_ME' );
define( 'AUTH_SALT', 'CHANGE_ME' );
define( 'SECURE_AUTH_SALT', 'CHANGE_ME' );
define( 'LOGGED_IN_SALT', 'CHANGE_ME' );
define( 'NONCE_SALT', 'CHANGE_ME' );

// Address. Keep https.
define( 'WP_HOME', 'https://CHANGE_ME' );
define( 'WP_SITEURL', 'https://CHANGE_ME' );
define( 'FORCE_SSL_ADMIN', true );

// If a proxy or load balancer handles HTTPS, uncomment this. Only do so if visitors
// cannot reach this server directly, because they could forge the header.
// if ( 'https' === ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) { $_SERVER['HTTPS'] = 'on'; }

// Errors go to a log file outside the public folder, and never to visitors.
define( 'WP_ENVIRONMENT_TYPE', 'production' );
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );

// No code changes from the admin. Plugins and themes are updated by deployment.
// Remove DISALLOW_FILE_MODS temporarily if you update from the admin instead.
define( 'DISALLOW_FILE_EDIT', true );
define( 'DISALLOW_FILE_MODS', true );

// Run wp-cron.php from a real cron job every minute. See docs/DEPLOYMENT.md.
define( 'DISABLE_WP_CRON', true );

// Nocturne. Anything left out can be set in the admin or is off.
define( 'NOCTURNE_CRM_URL', 'https://CHANGE_ME/leads' );
define( 'NOCTURNE_CRM_SECRET', 'CHANGE_ME' );
define( 'NOCTURNE_CRM_ALLOWED_HOST', 'CHANGE_ME' );
define( 'NOCTURNE_CRM_ENABLED', '0' );
// Raise only after HTTPS has worked for a while: 'max-age=86400', then
// 'max-age=31536000; includeSubDomains', then add '; preload'.
define( 'NOCTURNE_HSTS', 'max-age=300' );
// 'report-only' logs policy problems in the browser console instead of blocking.
define( 'NOCTURNE_CSP_MODE', 'report-only' );
// Email. Leave out to use the host's own mail.
// define( 'NOCTURNE_SMTP_HOST', '' );
// define( 'NOCTURNE_SMTP_PORT', '587' );
// define( 'NOCTURNE_SMTP_USER', '' );
// define( 'NOCTURNE_SMTP_PASSWORD', '' );
// define( 'NOCTURNE_MAIL_FROM', '' );
// Optional Cloudflare Turnstile.
// define( 'NOCTURNE_TURNSTILE_SITE_KEY', '' );
// define( 'NOCTURNE_TURNSTILE_SECRET', '' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
