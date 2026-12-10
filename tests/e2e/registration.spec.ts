import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { EDITOR, login, wp } from './wp';

const MAIL = 'http://127.0.0.1:8025/api/v1';
const CRM = 'http://127.0.0.1:8090';
const unique = () => `e2e-${ Date.now() }-${ Math.floor( Math.random() * 1e6 ) }@example.com`;
const sql = ( q: string ) => wp( 'db', 'query', q, '--skip-column-names' );
const runCron = () => wp( 'cron', 'event', 'run', 'nocturne_dispatch', 'nocturne_send_confirmation' );
const resetLimits = () => sql( 'DELETE FROM nctwp_nocturne_rate_limits' );

async function fill( page: Page, email: string, screening = 'Opening Night', seats = '2' ) {
	const option = await page.locator( '#nct-seat-screening option', { hasText: screening } ).getAttribute( 'value' );
	await page.getByLabel( 'Screening' ).selectOption( option );
	await page.getByLabel( 'Number of seats' ).selectOption( seats );
	await page.getByLabel( 'Name' ).fill( 'Ada Test Person' );
	await page.getByLabel( 'Email' ).fill( email );
	await page.getByRole( 'checkbox' ).check();
}
const human = ( page: Page ) => page.waitForTimeout( 2500 ); // The form refuses instant submissions.
const submit = ( page: Page ) => page.getByRole( 'button', { name: 'Reserve my seats' } ).click();

test.beforeEach( () => resetLimits() );
test.afterAll( () => {
	sql( "DELETE o FROM nctwp_nocturne_outbox o JOIN nctwp_nocturne_registrations r ON r.id = o.registration_id WHERE r.email LIKE 'e2e-%'" );
	sql( "DELETE FROM nctwp_nocturne_registrations WHERE email LIKE 'e2e-%'" );
	resetLimits();
} );

test( 'a reservation is saved, confirmed by email and delivered to the CRM', async ( { page, request } ) => {
	const email = unique();
	await page.goto( '/register/?utm_source=poster&utm_campaign=launch' );
	await fill( page, email );
	await human( page );
	await submit( page );
	await expect( page.getByRole( 'status' ) ).toContainText( 'Thank you' );
	await expect( page.getByRole( 'status' ) ).toBeFocused();
	expect( page.url() ).not.toContain( 'example.com' );

	runCron();
	const leads = await ( await request.get( `${ CRM }/leads` ) ).json();
	const lead = leads.find( ( l: any ) => l.lead.email === email )?.lead;
	expect( lead ).toMatchObject( { first_name: 'Ada', last_name: 'Test Person', seats: 2, event_name: 'Opening Night', utm_source: 'poster', campaign: 'launch', source: 'nocturne-website' } );

	const mail = await ( await request.get( `${ MAIL }/search?query=to:${ email }` ) ).json();
	expect( mail.messages ).toHaveLength( 1 );
	expect( mail.messages[ 0 ].Subject ).toBe( 'Your seats for Opening Night' );
} );

test( 'a repeat reservation looks the same but is not saved twice', async ( { page } ) => {
	const email = unique();
	for ( let i = 0; i < 2; i++ ) {
		await page.goto( '/register/' );
		await fill( page, email );
		await human( page );
		await submit( page );
		await expect( page.getByRole( 'status' ) ).toContainText( 'Thank you' );
	}
	expect( sql( `SELECT COUNT(*) FROM nctwp_nocturne_registrations WHERE email = '${ email }'` ) ).toBe( '1' );
} );

test( 'errors are listed, focused and accessible, and typing is kept', async ( { page } ) => {
	await page.goto( '/register/' );
	await page.locator( 'form.nct-form' ).evaluate( ( f: HTMLFormElement ) => { f.noValidate = true; } );
	await page.getByLabel( 'Name' ).fill( 'Ada Test' );
	await page.getByLabel( 'Phone' ).fill( 'not a phone' );
	await human( page );
	await submit( page );

	const alert = page.getByRole( 'alert' );
	await expect( alert ).toBeFocused();
	await expect( alert.getByRole( 'listitem' ) ).toHaveCount( 4 );
	await expect( page.getByLabel( 'Name' ) ).toHaveValue( 'Ada Test' );
	await expect( page.getByLabel( 'Email' ) ).toHaveAccessibleDescription( /Enter an email/ );
	const { violations } = await new AxeBuilder( { page } ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
	expect( violations.map( ( v ) => v.id ) ).toEqual( [] );
	await alert.getByRole( 'link' ).first().click();
	await expect( page.getByLabel( 'Screening' ) ).toBeFocused();
} );

test( 'it works with only a keyboard and without JavaScript', async ( { browser } ) => {
	const page = await browser.newPage( { javaScriptEnabled: false } );
	const email = unique();
	await page.goto( '/register/' );
	await fill( page, email );
	await human( page );
	await page.getByRole( 'button', { name: 'Reserve my seats' } ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByRole( 'status' ) ).toContainText( 'Thank you' );
} );

test( 'bots are refused: filled trap, instant submission, forged time', async ( { page } ) => {
	for ( const attack of [ 'trap', 'instant', 'forged' ] ) {
		const email = unique();
		await page.goto( '/register/' );
		await fill( page, email );
		if ( attack !== 'instant' ) { await human( page ); }
		if ( attack === 'trap' ) { await page.locator( '[name=nct_leave_empty]' ).evaluate( ( e: HTMLInputElement ) => { e.value = 'spam'; } ); }
		if ( attack === 'forged' ) { await page.locator( '[name=nct_loaded]' ).evaluate( ( e: HTMLInputElement ) => { e.value = '1000000000.abc'; } ); }
		await submit( page );
		await expect( page.getByRole( 'alert' ), attack ).toContainText( 'could not accept' );
		expect( sql( `SELECT COUNT(*) FROM nctwp_nocturne_registrations WHERE email = '${ email }'` ) ).toBe( '0' );
	}
} );

test( 'direct posts are refused without a valid nonce, method or type', async ( { request } ) => {
	const url = '/wp-admin/admin-post.php';
	const email = unique();
	await request.post( url, { form: { action: 'nocturne_register', kind: 'newsletter', email, consent: '1' } } );
	expect( sql( `SELECT COUNT(*) FROM nctwp_nocturne_registrations WHERE email = '${ email }'` ) ).toBe( '0' );
	expect( ( await request.get( `${ url }?action=nocturne_register` ) ).status() ).toBe( 405 );
	expect( ( await request.post( `${ url }?action=nocturne_register`, { data: { a: 1 } } ) ).status() ).toBe( 415 );
} );

test( 'a full screening sells out and cannot be overbooked', async ( { browser } ) => {
	// "Drawn by Hand" has four seats. Two people ask for three each, at once.
	const pages = await Promise.all( [ browser.newPage(), browser.newPage() ] );
	for ( const page of pages ) {
		await page.goto( '/register/' );
		await fill( page, unique(), 'Drawn by Hand', '3' );
	}
	await human( pages[ 0 ] );
	await Promise.all( pages.map( submit ) );
	await Promise.all( pages.map( ( p ) => p.waitForURL( /form=/ ) ) );
	const thanked = await Promise.all( pages.map( ( p ) => p.getByRole( 'status' ).count() ) );
	expect( thanked.sort() ).toEqual( [ 0, 1 ] );
	const id = sql( "SELECT ID FROM nctwp_posts WHERE post_name = 'drawn-by-hand' AND post_type = 'nct_screening'" );
	expect( sql( `SELECT SUM(seats) FROM nctwp_nocturne_registrations WHERE screening_id = ${ id }` ) ).toBe( '3' );
} );

test( 'CRM failures are retried and then delivered once', async ( { page, request } ) => {
	const email = unique();
	const due = () => sql( 'UPDATE nctwp_nocturne_outbox SET next_attempt_at = UTC_TIMESTAMP()' );
	const row = () => sql( `SELECT o.status, o.attempts FROM nctwp_nocturne_outbox o JOIN nctwp_nocturne_registrations r ON r.id = o.registration_id WHERE r.email = '${ email }'` );
	await request.post( `${ CRM }/mode` );
	try {
		await page.goto( '/register/' );
		await fill( page, email );
		await human( page );
		await submit( page );
		await expect( page.getByRole( 'status' ) ).toBeVisible();
		due(); wp( 'cron', 'event', 'run', 'nocturne_dispatch' );
		expect( row() ).toBe( 'pending\t1' );
	} finally {
		await request.post( `${ CRM }/mode` );
	}
	due(); wp( 'cron', 'event', 'run', 'nocturne_dispatch' );
	expect( row() ).toBe( 'sent\t2' );
	const leads = await ( await request.get( `${ CRM }/leads` ) ).json();
	expect( leads.filter( ( l: any ) => l.lead.email === email ) ).toHaveLength( 1 );
} );

test( 'the newsletter form works from the homepage', async ( { page } ) => {
	const email = unique();
	await page.goto( '/' );
	await page.getByRole( 'textbox', { name: 'Email' } ).fill( email );
	await page.getByRole( 'checkbox' ).check();
	await human( page );
	await page.getByRole( 'button', { name: 'Sign up' } ).click();
	await expect( page.getByRole( 'status' ) ).toContainText( 'on the list' );
	expect( sql( `SELECT kind FROM nctwp_nocturne_registrations WHERE email = '${ email }'` ) ).toBe( 'newsletter' );
} );

test( 'a Festival Editor can view and export, but not delete or change CRM settings', async ( { page, playwright } ) => {
	await login( page );
	await page.goto( '/wp-admin/admin.php?page=nocturne-registrations' );
	await expect( page.getByRole( 'heading', { name: 'Registrations', level: 1 } ) ).toBeVisible();
	await expect( page.getByText( 'Delete permanently' ) ).toHaveCount( 0 );
	const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.getByRole( 'link', { name: 'Export to CSV' } ).click() ] );
	expect( download.suggestedFilename() ).toMatch( /\.csv$/ );
	expect( sql( "SELECT event FROM nctwp_nocturne_audit_log WHERE event = 'registrations_exported' LIMIT 1" ) ).toBe( 'registrations_exported' );

	const status = async ( path: string ) => ( await page.request.get( path, { maxRedirects: 0 } ) ).status();
	expect( await status( '/wp-admin/options-general.php?page=nocturne-crm' ) ).toBe( 403 );
	expect( await status( '/wp-admin/admin-post.php?action=nocturne_delete&id=1' ) ).toBe( 403 );
	expect( await status( '/wp-admin/admin-post.php?action=nocturne_crm_test' ) ).toBe( 403 );
	expect( await status( '/wp-admin/admin-post.php?action=nocturne_export' ) ).toBe( 403 ); // No nonce.
} );

test( 'visitors cannot reach registrations', async ( { request } ) => {
	const page = await request.get( '/wp-admin/admin.php?page=nocturne-registrations' );
	expect( page.url() ).toContain( 'wp-login.php' );
	const routes = JSON.stringify( await ( await request.get( '/wp-json/' ) ).json().catch( () => ( {} ) ) );
	expect( routes ).not.toMatch( /nocturne_registrations|\/nocturne\// );
	expect( await ( await request.get( '/wp-admin/admin-post.php?action=nocturne_export' ) ).text() ).not.toContain( '@example.com' );
} );
