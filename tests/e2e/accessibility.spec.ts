import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

export const PAGES = [
	'/', '/programme/', '/programme/?film_genre=drama', '/programme/paper-foxes/', '/schedule/',
	'/schedule/opening-night/', '/jury/', '/jury/hanae-orito/', '/dispatches/', '/dispatches/meet-the-jury/',
	'/genre/animation/', '/register/', '/about/', '/accessibility/', '/benchmark/', '/not-a-page/', '/?s=fox',
];

for ( const path of PAGES ) {
	test( `${ path } meets WCAG 2.2 AA checks and fits every width`, async ( { page } ) => {
		const errors: string[] = [];
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		page.on( 'console', ( m ) => m.type() === 'error' && ! m.text().includes( '404' ) && errors.push( m.text() ) );

		for ( const width of [ 320, 360, 768, 1280, 1920 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( path );
			const overflow = await page.evaluate( () => document.documentElement.scrollWidth - innerWidth );
			expect( overflow, `sideways scroll at ${ width }px` ).toBeLessThanOrEqual( 0 );
			if ( width === 360 || width === 1280 ) {
				const { violations } = await new AxeBuilder( { page } )
					.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice' ] ).analyze();
				expect( violations.map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target ).join( ' | ' ) }` ) ).toEqual( [] );
			}
		}
		await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
		expect( errors ).toEqual( [] );
	} );
}

test( 'the skip link is the first stop and goes to the main content', async ( { page } ) => {
	await page.goto( '/' );
	await page.keyboard.press( 'Tab' );
	const skip = page.locator( ':focus' );
	await expect( skip ).toHaveText( 'Skip to content' );
	await page.keyboard.press( 'Enter' );
	await expect( page ).toHaveURL( /#wp--skip-link--target/ );
} );

test( 'the mobile menu works with the keyboard', async ( { page } ) => {
	await page.setViewportSize( { width: 360, height: 800 } );
	await page.goto( '/' );
	await page.getByRole( 'button', { name: 'Open menu' } ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByRole( 'link', { name: 'Schedule', exact: true } ).first() ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await expect( page.getByRole( 'button', { name: 'Open menu' } ) ).toBeFocused();
} );

test( 'the grain animation stops when reduced motion is requested', async ( { page } ) => {
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	await page.goto( '/' );
	expect( await page.locator( '.nct-hero .wp-block-cover' ).evaluate( ( e ) => getComputedStyle( e, '::after' ).animationName ) ).toBe( 'none' );
} );

test( 'programme filters work without JavaScript', async ( { browser } ) => {
	const page = await browser.newPage( { javaScriptEnabled: false } );
	await page.goto( '/programme/' );
	await page.getByLabel( 'Genre' ).selectOption( 'Drama' );
	await page.getByLabel( 'Year' ).selectOption( '2026' );
	await page.getByRole( 'button', { name: 'Show films' } ).click();
	await expect( page.locator( '.nct-film-grid h2' ) ).toHaveText( [ 'Everything the Tide Kept', 'Salt and Static' ] );
	await page.getByRole( 'link', { name: 'Clear filters' } ).click();
	await expect( page.locator( '.nct-film-grid h2' ) ).toHaveCount( 14 );
} );

test( 'the pinned dispatch is listed first', async ( { page } ) => {
	await page.goto( '/dispatches/' );
	await expect( page.locator( '.nct-dispatches h2' ).first() ).toHaveText( 'Fourteen films for ten nights' );
} );

test( 'structured data is valid JSON of the right type', async ( { page } ) => {
	for ( const [ path, type ] of [ [ '/', 'Organization' ], [ '/programme/paper-foxes/', 'Movie' ], [ '/schedule/opening-night/', 'ScreeningEvent' ] ] ) {
		await page.goto( path );
		const data = JSON.parse( await page.locator( 'script[type="application/ld+json"]' ).first().textContent() as string );
		expect( data[ '@type' ] ).toBe( type );
		await expect( page.locator( 'link[rel=canonical]' ) ).toHaveCount( 1 );
		await expect( page.locator( 'meta[name=description]' ) ).toHaveCount( 1 );
	}
} );
