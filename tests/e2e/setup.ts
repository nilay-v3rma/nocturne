import { randomBytes } from 'node:crypto';
import { chromium } from '@playwright/test';
import { EDITOR, enterPassword, totp, wp } from './wp';

const CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

/** Create a Festival Editor with a one-off password and two-factor secret; remove it afterwards. */
export default async function setup() {
	process.env.E2E_PASSWORD = randomBytes( 18 ).toString( 'hex' );
	process.env.E2E_TOTP = [ ...randomBytes( 32 ) ].map( ( b ) => CHARS[ b & 31 ] ).join( '' );
	const remove = () => { try { wp( 'user', 'delete', EDITOR, '--yes' ); } catch { /* not there */ } };
	remove();
	wp( 'db', 'query', 'DELETE FROM nctwp_nocturne_rate_limits' );
	wp( 'user', 'create', EDITOR, 'e2e@example.com', '--role=festival_editor', `--user_pass=${ process.env.E2E_PASSWORD }` );
	wp( 'user', 'meta', 'update', EDITOR, '_two_factor_totp_key', process.env.E2E_TOTP );
	wp( 'user', 'meta', 'update', EDITOR, '_two_factor_enabled_providers', '["Two_Factor_Totp"]', '--format=json' );
	wp( 'user', 'meta', 'update', EDITOR, '_two_factor_provider', 'Two_Factor_Totp' );

	const browser = await chromium.launch( { channel: 'chrome' } );
	const page = await browser.newPage( { baseURL: 'https://nocturne.localhost:8443', ignoreHTTPSErrors: true } );
	await enterPassword( page );
	await page.locator( '#authcode' ).fill( totp( process.env.E2E_TOTP ) );
	// The form submits itself once six digits are entered.
	await page.waitForURL( /wp-admin/ );
	process.env.E2E_COOKIES = JSON.stringify( await page.context().cookies() );
	await browser.close();
	return remove;
}
