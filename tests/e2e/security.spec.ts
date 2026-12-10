import { randomBytes } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { EDITOR, enterPassword, login, totp, totpSecret, wp } from './wp';

const resetLimits = () => wp( 'db', 'query', 'DELETE FROM nctwp_nocturne_rate_limits' );
test.beforeEach( () => { resetLimits(); } );
test.afterAll( () => { resetLimits(); } );

test( 'a password alone does not sign an editor in', async ( { page } ) => {
	await enterPassword( page );
	await expect( page.locator( '#authcode' ) ).toBeVisible();
	await page.goto( '/wp-admin/' );
	await expect( page ).toHaveURL( /wp-login\.php/ );
} );

test( 'a wrong two-factor code is refused', async ( { page } ) => {
	await enterPassword( page );
	const wrong = String( ( Number( totp( totpSecret() ) ) + 1 ) % 1e6 ).padStart( 6, '0' );
	await page.locator( '#authcode' ).fill( wrong );
	await expect( page.locator( '#login_error' ) ).toBeVisible();
	await page.goto( '/wp-admin/' );
	await expect( page ).toHaveURL( /wp-login\.php/ );
} );

test( 'five wrong passwords lock the account, even for the right password', async ( { page } ) => {
	for ( let i = 0; i < 5; i++ ) {
		await enterPassword( page, EDITOR, 'wrong password' );
		await expect( page.locator( '#login_error' ) ).toContainText( 'Those details are not right' );
	}
	await enterPassword( page );
	await expect( page.locator( '#login_error' ) ).toContainText( 'Too many attempts' );
} );

test( 'login and reset messages do not reveal whether an account exists', async ( { page } ) => {
	const messages = [];
	for ( const user of [ EDITOR, 'nobody-here' ] ) {
		await enterPassword( page, user, 'wrong password' );
		messages.push( await page.locator( '#login_error' ).innerText() );
	}
	expect( messages[ 0 ] ).toBe( messages[ 1 ] );

	for ( const user of [ EDITOR, 'nobody-here' ] ) {
		await page.goto( '/wp-login.php?action=lostpassword' );
		await page.locator( '#user_login' ).fill( user );
		await page.locator( '#wp-submit' ).click();
		await expect( page ).toHaveURL( /checkemail=confirm/ );
	}
} );

test( 'an editor without two-factor login can reach only their profile', async ( { page } ) => {
	const user = 'e2e_new_editor';
	const password = randomBytes( 18 ).toString( 'hex' );
	wp( 'user', 'create', user, 'e2e-new@example.com', '--role=festival_editor', `--user_pass=${ password }` );
	try {
		await enterPassword( page, user, password );
		await expect( page ).toHaveURL( /profile\.php/ );
		await expect( page.getByText( 'One step before you start' ) ).toBeVisible();
		await page.goto( '/wp-admin/edit.php?post_type=nct_film' );
		await expect( page ).toHaveURL( /profile\.php/ );
		const nonce = await page.evaluate( () => ( window as any ).wpApiSettings?.nonce );
		const api = await page.request.get( '/wp-json/wp/v2/pages', { headers: nonce ? { 'X-WP-Nonce': nonce } : {} } );
		expect( [ 401, 403 ] ).toContain( api.status() );
	} finally {
		wp( 'user', 'delete', user, '--yes' );
	}
} );

test( 'a Festival Editor cannot open administrator screens', async ( { page } ) => {
	await login( page );
	for ( const path of [ 'users.php', 'plugins.php', 'themes.php', 'site-editor.php', 'options-general.php', 'options-general.php?page=nocturne-crm', 'tools.php?page=nocturne-health', 'user-new.php', 'theme-editor.php' ] ) {
		const response = await page.goto( `/wp-admin/${ path }` );
		expect( response!.status(), path ).toBe( 403 );
	}
} );

test( 'anonymous visitors cannot use the API or find usernames', async ( { request } ) => {
	for ( const path of [ '/wp-json/', '/wp-json/wp/v2/users', '/wp-json/wp/v2/users/1', '/wp-json/wp/v2/pages', '/wp-json/wp/v2/nct_film', '/?rest_route=/wp/v2/users', '/wp-json/oembed/1.0/embed?url=https://nocturne.localhost:8443/' ] ) {
		expect( ( await request.get( path ) ).status(), path ).toBe( 401 );
	}
	for ( const path of [ '/?author=1', '/author/nocturne_admin/', '/author/nocturne_admin/feed/', '/wp-sitemap-users-1.xml' ] ) {
		const response = await request.get( path );
		expect( response.status(), path ).toBe( 404 );
		expect( response.url() ).not.toContain( 'nocturne_admin/x' );
	}
	expect( await ( await request.get( '/feed/?post_type=nct_dispatch' ) ).text() ).not.toContain( 'nocturne_admin' );
	expect( await ( await request.get( '/dispatches/meet-the-jury/' ) ).text() ).not.toContain( 'nocturne_admin' );
} );

test( 'cookies are Secure, HttpOnly and SameSite=Lax', async () => {
	const cookies = JSON.parse( process.env.E2E_COOKIES! );
	const session = cookies.filter( ( c: any ) => /^wordpress_/.test( c.name ) );
	expect( session.length ).toBeGreaterThan( 2 );
	for ( const c of session ) {
		expect( { name: c.name, secure: c.secure, httpOnly: c.httpOnly, sameSite: c.sameSite } )
			.toEqual( { name: c.name, secure: true, httpOnly: true, sameSite: 'Lax' } );
	}
} );

test( 'the public pages set no cookies', async ( { page } ) => {
	for ( const path of [ '/', '/register/', '/programme/paper-foxes/' ] ) {
		await page.goto( path );
	}
	expect( await page.context().cookies() ).toEqual( [] );
} );

test( 'the policy blocks injected scripts', async ( { page } ) => {
	await page.goto( '/' );
	const ran = await page.evaluate( async () => {
		const el = document.createElement( 'div' );
		el.innerHTML = '<img src="x:" onerror="window.pwned = 1">';
		document.body.append( el );
		const script = document.createElement( 'script' );
		script.textContent = 'window.pwned = 2';
		document.body.append( script );
		await new Promise( ( r ) => setTimeout( r, 500 ) );
		return ( window as any ).pwned;
	} );
	expect( ran ).toBeUndefined();
} );

for ( const path of [ 'index.php', 'post-new.php?post_type=nct_film', 'edit.php?post_type=nct_screening', 'admin.php?page=nocturne-registrations', 'upload.php', 'profile.php' ] ) {
	test( `the admin policy does not break ${ path }`, async ( { page } ) => {
		const problems: string[] = [];
		page.on( 'console', ( m ) => /Content Security Policy/i.test( m.text() ) && problems.push( m.text() ) );
		await login( page );
		const response = await page.goto( `/wp-admin/${ path }` );
		expect( response!.status() ).toBe( 200 );
		// WordPress sends a shorter policy of its own; make sure ours is the one in force.
		expect( response!.headers()[ 'content-security-policy' ] ).toContain( "script-src 'self'" );
		await page.waitForTimeout( 1500 );
		expect( problems ).toEqual( [] );
	} );
}

test( 'the toolbar works for editors on public pages', async ( { page } ) => {
	const problems: string[] = [];
	page.on( 'console', ( m ) => /Content Security Policy/i.test( m.text() ) && problems.push( m.text() ) );
	await login( page );
	await page.goto( '/' );
	await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
	expect( problems ).toEqual( [] );
} );
