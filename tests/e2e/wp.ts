import { createHmac } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import type { Page } from '@playwright/test';

export const EDITOR = 'e2e_editor';
/** Throwaway two-factor secret for the test account. */
export const totpSecret = () => process.env.E2E_TOTP!;

/** Run WP-CLI in the development environment. */
export function wp( ...args: string[] ): string {
	return execFileSync( 'docker', [ 'compose', '--progress', 'quiet', 'run', '--rm', '-T', 'cli', ...args ], {
		encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

/** The six-digit code an authenticator app would show (RFC 6238). */
export function totp( secret: string, time = Date.now() ): string {
	const bits = [ ...secret ].map( ( c ) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf( c ).toString( 2 ).padStart( 5, '0' ) ).join( '' );
	const key = Buffer.from( bits.match( /.{8}/g )!.map( ( b ) => parseInt( b, 2 ) ) );
	const step = Buffer.alloc( 8 );
	step.writeBigUInt64BE( BigInt( Math.floor( time / 30_000 ) ) );
	const hash = createHmac( 'sha1', key ).update( step ).digest();
	const at = hash[ 19 ] & 15;
	return String( ( hash.readUInt32BE( at ) & 0x7fffffff ) % 1e6 ).padStart( 6, '0' );
}

export async function enterPassword( page: Page, user = EDITOR, password = process.env.E2E_PASSWORD! ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( user );
	await page.locator( '#user_pass' ).fill( password );
	await page.locator( '#wp-submit' ).click();
}

/** Reuse the session from setup: each two-factor code works only once every 30 seconds. */
export async function login( page: Page ) {
	await page.context().addCookies( JSON.parse( process.env.E2E_COOKIES! ) );
}
