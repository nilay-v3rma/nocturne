import { expect, test, type Page } from '@playwright/test';
import { login, wp } from './wp';

async function openEditor( page: Page, type: string ) {
	await page.goto( `/wp-admin/post-new.php?post_type=${ type }` );
	await page.waitForFunction( () => ( window as any ).wp?.data?.select( 'core/editor' )?.getCurrentPostType() );
	await page.evaluate( () => {
		const prefs = ( window as any ).wp.data.dispatch( 'core/preferences' );
		prefs.set( 'core/edit-post', 'welcomeGuide', false );
		prefs.set( 'core', 'enableChoosePatternModal', false );
	} );
}

async function setTitle( page: Page, title: string ) {
	const frame = page.frameLocator( 'iframe[name="editor-canvas"]' );
	await frame.locator( '.editor-post-title__input' ).fill( title );
}

async function publish( page: Page ) {
	await page.getByRole( 'button', { name: 'Publish', exact: true } ).first().click();
	await page.getByRole( 'region', { name: 'Editor publish' } ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
}

const published = ( page: Page ) => expect.poll( () => page.evaluate(
	() => ( window as any ).wp.data.select( 'core/editor' ).getCurrentPostAttribute( 'status' )
), { timeout: 20_000 } ).toBe( 'publish' );

const postId = ( page: Page ) => page.evaluate( () => ( window as any ).wp.data.select( 'core/editor' ).getCurrentPostId() as number );

test.describe( 'Festival Editor', () => {
	const made: number[] = [];
	test.beforeEach( ( { page } ) => login( page ) );
	test.afterAll( () => { if ( made.length ) { wp( 'post', 'delete', ...made.map( String ), '--force' ); } } );

	test( 'adds a screening without code and it appears on the site', async ( { page } ) => {
		await openEditor( page, 'nct_screening' );
		await setTitle( page, 'E2E Screening' );
		await page.getByLabel( 'Date and start time (required)' ).fill( '2031-03-04T21:15' );
		await page.getByLabel( 'Venue (required)' ).fill( 'Test Hall' );
		await page.getByLabel( 'Number of seats (required)' ).fill( '42' );
		await page.getByRole( 'searchbox', { name: 'Search films' } ).fill( 'paper' );
		await page.getByRole( 'checkbox', { name: 'Paper Foxes' } ).check();
		await publish( page );
		await published( page );

		const id = await postId( page );
		made.push( id );
		const meta = await page.evaluate( ( i ) => ( window as any ).wp.apiFetch( { path: `/wp/v2/nct_screening/${ i }` } ), id );
		expect( meta.meta ).toMatchObject( { nct_starts_at: '2031-03-04T21:15', nct_venue: 'Test Hall', nct_capacity: 42 } );
		expect( meta.meta.nct_film_ids ).toHaveLength( 1 );

		await page.goto( '/wp-admin/edit.php?post_type=nct_screening' );
		const row = page.locator( `#post-${ id }` );
		await expect( row ).toContainText( 'Tue 4 Mar 2031, 21:15' );
		await expect( row ).toContainText( 'Paper Foxes' );

		await page.goto( '/schedule/' );
		await expect( page.getByRole( 'link', { name: 'E2E Screening', exact: true } ) ).toBeVisible();
	} );

	for ( const [ type, archive ] of [ [ 'nct_person', 'jury' ], [ 'nct_dispatch', 'dispatches' ] ] ) {
		test( `adds a ${ type } and it appears on the site`, async ( { page } ) => {
			await openEditor( page, type );
			await setTitle( page, `E2E ${ type }` );
			await publish( page );
			await published( page );
			made.push( await postId( page ) );
			await page.goto( `/${ archive }/` );
			await expect( page.getByRole( 'link', { name: `E2E ${ type }` } ) ).toBeVisible();
		} );
	}

	test( 'is told what is missing, then can publish a film', async ( { page } ) => {
		await openEditor( page, 'nct_film' );
		await setTitle( page, 'E2E Film' );
		await page.getByLabel( 'Trailer link' ).fill( 'https://evil.example/video' );
		await publish( page );
		await expect( page.getByRole( 'region', { name: 'Editor content' } ).getByText( 'Not published yet. Please fill in "Director"' ) ).toBeVisible();
		expect( await page.evaluate( () => ( window as any ).wp.data.select( 'core/editor' ).getCurrentPostAttribute( 'status' ) ) ).not.toBe( 'publish' );

		await page.evaluate( () => ( window as any ).wp.data.dispatch( 'core/editor' ).editPost( { meta: { nct_director: 'Test Director', nct_trailer_url: '' }, status: 'publish' } ) );
		await page.evaluate( () => ( window as any ).wp.data.dispatch( 'core/editor' ).savePost() );
		await published( page );
		await expect( page.getByRole( 'region', { name: 'Editor content' } ).getByText( 'Not published yet' ) ).toHaveCount( 0 );
		made.push( await postId( page ) );
		await page.goto( '/programme/' );
		await expect( page.getByRole( 'link', { name: 'E2E Film' } ) ).toBeVisible();
	} );

	test( 'cannot publish an incomplete screening through the API', async ( { page } ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=nct_screening' );
		const code = await page.evaluate( () => ( window as any ).wp.apiFetch( {
			path: '/wp/v2/nct_screening', method: 'POST',
			data: { title: 'Bad', status: 'publish', meta: { nct_starts_at: '2031-02-31T10:00', nct_venue: 'X', nct_capacity: 5, nct_film_ids: [ 1 ] } },
		} ).then( () => 'saved', ( e: any ) => e.code ) );
		expect( code ).toBe( 'nocturne_incomplete' );
	} );

	test( 'can edit image alt text and pages', async ( { page } ) => {
		await page.goto( '/wp-admin/' );
		await page.goto( '/wp-admin/post-new.php?post_type=nct_film' );
		const result = await page.evaluate( async () => {
			const fetch = ( window as any ).wp.apiFetch;
			const [ image ] = await fetch( { path: '/wp/v2/media?per_page=1' } );
			await fetch( { path: `/wp/v2/media/${ image.id }`, method: 'POST', data: { alt_text: image.alt_text } } );
			const [ home ] = await fetch( { path: '/wp/v2/pages?slug=home&context=edit' } );
			return home.title.raw;
		} );
		expect( result ).toBe( 'Home' );
	} );

	for ( const path of [ 'plugins.php', 'users.php', 'options-general.php', 'site-editor.php', 'themes.php', 'plugin-install.php' ] ) {
		test( `cannot open ${ path }`, async ( { page } ) => {
			const response = await page.goto( `/wp-admin/${ path }` );
			expect( response!.status() ).toBe( 403 );
		} );
	}
} );

test( 'visitors cannot change content through the API', async ( { request } ) => {
	for ( const type of [ 'nct_film', 'nct_screening', 'nct_person', 'nct_dispatch', 'pages' ] ) {
		const response = await request.post( `/wp-json/wp/v2/${ type }`, { data: { title: 'x', status: 'publish' } } );
		expect( response.status(), type ).toBe( 401 );
	}
	const drafts = await request.get( '/wp-json/wp/v2/nct_film?status=draft' );
	expect( drafts.status() ).toBe( 400 );
} );
