import { execFileSync } from 'node:child_process';
import type { Page } from '@playwright/test';

export const EDITOR = 'e2e_editor';

/** Run WP-CLI in the development environment. */
export function wp( ...args: string[] ): string {
	return execFileSync( 'docker', [ 'compose', '--progress', 'quiet', 'run', '--rm', '-T', 'cli', ...args ], {
		encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

export async function login( page: Page ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( EDITOR );
	await page.locator( '#user_pass' ).fill( process.env.E2E_PASSWORD! );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin/ );
}
