// Draws the demo posters, portraits and banners as original SVG art.
// Usage: node seed/art/generate.mjs   (needs Google Chrome and Docker)
// The resulting WebP files are committed, so this is only needed to change the art.
import { readFileSync, writeFileSync, mkdtempSync, mkdirSync, renameSync, rmSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const root = resolve( import.meta.dirname, '../..' );
const data = JSON.parse( readFileSync( join( root, 'seed/data.json' ) ) );
const work = mkdtempSync( join( tmpdir(), 'nocturne-art-' ) );
const font = ( f ) => readFileSync( join( root, 'wp-content/themes/nocturne-theme/assets/fonts', f ) ).toString( 'base64' );
const css = `@font-face{font-family:B;src:url(data:font/woff2;base64,${ font( 'bodoni-moda-latin-wght-normal.woff2' ) });font-weight:400 900}
@font-face{font-family:S;src:url(data:font/woff2;base64,${ font( 'instrument-sans-latin-wght-normal.woff2' ) });font-weight:400 700}
html,body{margin:0;background:#000}svg{display:block}`;

// Repeatable randomness, so the same title always gives the same picture.
function random( seed ) {
	let a = [ ...seed ].reduce( ( h, c ) => Math.imul( h ^ c.charCodeAt( 0 ), 16777619 ) >>> 0, 2166136261 );
	return () => {
		a = ( a + 0x6d2b79f5 ) | 0;
		let t = Math.imul( a ^ ( a >>> 15 ), 1 | a );
		t = ( t + Math.imul( t ^ ( t >>> 7 ), 61 | t ) ) ^ t;
		return ( ( t ^ ( t >>> 14 ) ) >>> 0 ) / 4294967296;
	};
}
const range = ( n ) => [ ...Array( n ).keys() ];
const ridge = ( r, w, h, y, amp, steps = 14 ) => `M0 ${ h } L0 ${ y } ` +
	range( steps ).map( ( i ) => `L${ ( ( i + 0.5 ) * w ) / steps } ${ y - r() * amp }` ).join( ' ' ) + ` L${ w } ${ y } L${ w } ${ h }Z`;
const wave = ( w, h, y, amp, len, phase ) => `M0 ${ h } ` + range( 41 ).map( ( i ) => {
	const x = ( i * w ) / 40;
	return `L${ x } ${ y + Math.sin( x / len + phase ) * amp }`;
} ).join( ' ' ) + ` L${ w } ${ h }Z`;

const motifs = {
	sea: ( r, w, h, [ , b, c ] ) => `<circle cx="${ w * ( 0.35 + r() * 0.3 ) }" cy="${ h * 0.36 }" r="${ w * 0.17 }" fill="${ c }"/>` +
		range( 9 ).map( ( i ) => `<path d="${ wave( w, h, h * ( 0.44 + i * 0.045 ), 6 + i * 2.5, 60 + r() * 60, r() * 6 ) }" fill="${ b }" opacity="${ 0.2 + i * 0.03 }"/>` ).join( '' ),
	beam: ( r, w, h, [ , b, c ] ) => `<path d="M${ w * 0.5 } ${ h * 0.12 } L${ w * -0.1 } ${ h * 0.78 } L${ w * 1.1 } ${ h * 0.78 }Z" fill="url(#beam)"/><circle cx="${ w / 2 }" cy="${ h * 0.12 }" r="${ w * 0.03 }" fill="${ c }"/>` +
		range( 9 ).map( ( i ) => `<g fill="#000" opacity=".75"><circle cx="${ ( i + 0.5 ) * w / 9 }" cy="${ h * 0.7 + r() * 18 }" r="${ w * 0.036 }"/><rect x="${ i * w / 9 + w * 0.008 }" y="${ h * 0.735 }" width="${ w / 9 - w * 0.016 }" height="${ h * 0.2 }" rx="${ w * 0.04 }"/></g>` ).join( '' ) + `<rect y="${ h * 0.775 }" width="${ w }" height="${ h }" fill="${ b }" opacity=".35"/>`,
	hills: ( r, w, h, [ , b, c ] ) => `<circle cx="${ w * 0.68 }" cy="${ h * 0.3 }" r="${ w * 0.12 }" fill="${ c }"/>` +
		range( 6 ).map( ( i ) => `<path d="${ wave( w, h, h * ( 0.42 + i * 0.08 ), 40 - i * 3, 120 + r() * 90, r() * 6 ) }" fill="${ i % 2 ? '#000' : b }" opacity="${ 0.3 + i * 0.06 }"/>` ).join( '' ),
	peaks: ( r, w, h, [ , b, c ] ) => range( 4 ).map( ( i ) => `<path d="${ ridge( r, w, h, h * ( 0.5 + i * 0.1 ), h * ( 0.26 - i * 0.04 ), 7 + i * 2 ) }" fill="${ i === 0 ? c : b }" opacity="${ 0.75 - i * 0.12 }"/>` ).join( '' ),
	windows: ( r, w, h, [ a, b, c ] ) => range( 9 * 7 ).map( ( i ) => {
		const x = ( i % 7 ) * w / 7, y = Math.floor( i / 7 ) * h * 0.078 + h * 0.06;
		return `<rect x="${ x + 16 }" y="${ y }" width="${ w / 7 - 32 }" height="${ h * 0.056 }" fill="${ r() > 0.88 ? c : b }" opacity="${ 0.45 + r() * 0.5 }"/>`;
	} ).join( '' ) + `<rect width="${ w }" height="${ h }" fill="url(#fade)"/>`,
	moon: ( r, w, h, [ a, b, c ] ) => `<circle cx="${ w / 2 }" cy="${ h * 0.36 }" r="${ w * 0.29 }" fill="${ c }"/><circle cx="${ w * 0.6 }" cy="${ h * 0.32 }" r="${ w * 0.27 }" fill="${ a }" opacity=".93"/>` +
		range( 46 ).map( ( i ) => { const x = i * w / 45, t = h * 0.1 + r() * h * 0.16; return `<path d="M${ x } ${ h } Q${ x + r() * 30 - 15 } ${ h * 0.75 } ${ x + r() * 70 - 35 } ${ h * 0.82 - t }" stroke="${ b }" stroke-width="${ 2 + r() * 4 }" fill="none" opacity=".8"/>`; } ).join( '' ),
	rings: ( r, w, h, [ , b, c ] ) => range( 13 ).map( ( i ) => `<circle cx="${ w * 0.5 }" cy="${ h * 0.38 }" r="${ w * ( 0.06 + i * 0.045 ) }" fill="none" stroke="${ i % 4 ? b : c }" stroke-width="${ 2 + r() * 9 }" stroke-dasharray="${ 20 + r() * 260 } ${ 8 + r() * 60 }" opacity="${ 1 - i * 0.05 }"/>` ).join( '' ) + `<circle cx="${ w * 0.5 }" cy="${ h * 0.38 }" r="${ w * 0.035 }" fill="${ c }"/>`,
	rain: ( r, w, h, [ , b, c ] ) => range( 150 ).map( () => { const x = r() * w, y = r() * h * 0.75, l = 30 + r() * 150; return `<line x1="${ x }" y1="${ y }" x2="${ x - l * 0.16 }" y2="${ y + l }" stroke="${ r() > 0.9 ? c : b }" stroke-width="${ 1 + r() * 4 }" opacity="${ 0.3 + r() * 0.6 }"/>`; } ).join( '' ),
};

const esc = ( s ) => s.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' );
function lines( title, max ) {
	return title.split( ' ' ).reduce( ( out, word ) => {
		const last = out.at( -1 );
		if ( last && ( last + ' ' + word ).length <= max ) { out[ out.length - 1 ] = last + ' ' + word; } else { out.push( word ); }
		return out;
	}, [] );
}
const frame = ( w, h, [ a, b, c ], body ) => `<svg xmlns="http://www.w3.org/2000/svg" width="${ w }" height="${ h }" viewBox="0 0 ${ w } ${ h }"><defs>
<linearGradient id="sky" x2="0" y2="1"><stop stop-color="${ a }"/><stop offset=".7" stop-color="${ b }" stop-opacity=".55"/><stop offset="1" stop-color="${ a }"/></linearGradient>
<linearGradient id="fade" x2="0" y2="1"><stop offset=".45" stop-color="${ a }" stop-opacity="0"/><stop offset=".82" stop-color="${ a }" stop-opacity=".96"/></linearGradient>
<linearGradient id="beam" x2="0" y2="1"><stop stop-color="${ c }" stop-opacity=".95"/><stop offset="1" stop-color="${ c }" stop-opacity=".06"/></linearGradient>
<radialGradient id="glow"><stop stop-color="${ c }" stop-opacity=".75"/><stop offset="1" stop-color="${ c }" stop-opacity="0"/></radialGradient>
<filter id="grain"><feTurbulence baseFrequency=".8" numOctaves="2"/><feColorMatrix values="0 0 0 0 .5 0 0 0 0 .5 0 0 0 0 .5 0 0 0 .9 0"/></filter></defs>
<rect width="${ w }" height="${ h }" fill="${ a }"/><rect width="${ w }" height="${ h }" fill="url(#sky)"/>${ body }<rect width="${ w }" height="${ h }" filter="url(#grain)" opacity=".13" style="mix-blend-mode:overlay"/></svg>`;

const jobs = [];
for ( const f of data.films ) {
	const w = 800, h = 1200, t = lines( f.title, 13 );
	const top = h - 110 - ( t.length - 1 ) * 84;
	jobs.push( [ `film-${ f.slug }`, w, h, frame( w, h, f.colors, motifs[ f.motif ]( random( f.slug ), w, h, f.colors ) +
		`<rect width="${ w }" height="${ h }" fill="url(#fade)"/>` +
		t.map( ( l, i ) => `<text x="60" y="${ top + i * 84 }" font-family="B" font-weight="500" font-size="88" fill="#f4efe6">${ esc( l ) }</text>` ).join( '' ) +
		`<text x="62" y="${ h - 50 }" font-family="S" font-size="25" letter-spacing="3" fill="${ f.colors[ 2 ] }">${ esc( f.director.toUpperCase() ) }</text>` ) ] );
}
for ( const p of data.people ) {
	const w = 800, h = 1000, r = random( p.slug ), [ a, c ] = p.colors, x = w * ( 0.46 + r() * 0.08 );
	jobs.push( [ `person-${ p.slug }`, w, h, frame( w, h, [ a, c, c ],
		`<circle cx="${ w * ( r() > 0.5 ? 0.25 : 0.75 ) }" cy="${ h * 0.35 }" r="${ w * 0.62 }" fill="url(#glow)"/>
		<g fill="${ a }"><ellipse cx="${ x }" cy="${ h * 0.41 }" rx="${ 122 + r() * 18 }" ry="${ 150 + r() * 18 }" transform="rotate(${ r() * 14 - 7 } ${ x } ${ h * 0.5 })"/>
		<rect x="${ x - 56 }" y="${ h * 0.5 }" width="112" height="140"/><path d="M${ x - 340 } ${ h } Q${ x - 330 } ${ h * 0.68 } ${ x - 60 } ${ h * 0.62 } L${ x + 60 } ${ h * 0.62 } Q${ x + 330 } ${ h * 0.68 } ${ x + 340 } ${ h }Z"/></g>` ) ] );
}
const bannerMotifs = [ 'rings', 'windows', 'beam', 'sea', 'hills', 'rain' ];
data.dispatches.forEach( ( d, i ) => {
	const w = 1200, h = 675, colors = [ d.colors[ 0 ], d.colors[ 1 ], d.colors[ 1 ] ];
	jobs.push( [ `dispatch-${ d.slug }`, w, h, frame( w, h, colors, motifs[ bannerMotifs[ i ] ]( random( d.slug ), w, h, colors ) ) ] );
} );

// Hero and sharing image: a lighthouse whose beam is a projector.
function lighthouse( w, h ) {
	const r = random( 'lighthouse' ), lamp = [ w * 0.77, h * 0.3 ], sea = h * 0.66;
	return `<svg xmlns="http://www.w3.org/2000/svg" width="${ w }" height="${ h }" viewBox="0 0 ${ w } ${ h }"><defs>
	<linearGradient id="s" x2="0" y2="1"><stop stop-color="#07080d"/><stop offset=".62" stop-color="#14283a"/><stop offset=".68" stop-color="#24495a"/></linearGradient>
	<linearGradient id="w" x2="0" y2="1"><stop stop-color="#1a3a49"/><stop offset=".5" stop-color="#0d1a24"/><stop offset="1" stop-color="#0b0b0f"/></linearGradient>
	<linearGradient id="b" x1="1" x2="0"><stop stop-color="#ffd590" stop-opacity=".95"/><stop offset=".25" stop-color="#f2a541" stop-opacity=".55"/><stop offset="1" stop-color="#f2a541" stop-opacity=".04"/></linearGradient>
	<radialGradient id="g"><stop stop-color="#ffe2ad"/><stop offset=".3" stop-color="#f2a541" stop-opacity=".6"/><stop offset="1" stop-color="#f2a541" stop-opacity="0"/></radialGradient></defs>
	<rect width="${ w }" height="${ h }" fill="url(#s)"/>` +
	range( 70 ).map( () => `<circle cx="${ r() * w }" cy="${ r() * sea * 0.8 }" r="${ 0.5 + r() * 1.3 }" fill="#f4efe6" opacity="${ 0.2 + r() * 0.6 }"/>` ).join( '' ) +
	`<path d="M${ lamp } L-20 ${ h * -0.06 } L-20 ${ h * 0.5 }Z" fill="url(#b)"/>` +
	range( 60 ).map( () => { const t = r(), x = lamp[ 0 ] * ( 1 - t ), mid = lamp[ 1 ] * ( 1 - t ) + h * 0.22 * t; return `<circle cx="${ x }" cy="${ mid + ( r() - 0.5 ) * h * 0.5 * t }" r="${ 0.8 + r() * 1.8 }" fill="#ffe9c4" opacity="${ 0.25 + r() * 0.5 }"/>`; } ).join( '' ) +
	`<rect y="${ sea }" width="${ w }" height="${ h - sea }" fill="url(#w)"/>` +
	range( 60 ).map( () => { const y = sea + 4 + r() * r() * ( h - sea ) * 0.7, l = 20 + r() * 110; return `<rect x="${ lamp[ 0 ] * ( 0.15 + r() * 0.8 ) - l / 2 }" y="${ y }" width="${ l }" height="${ 1 + r() * 2 }" fill="#f2a541" opacity="${ 0.1 + r() * 0.4 }"/>`; } ).join( '' ) +
	`<path d="M${ w * 0.6 } ${ h } L${ w * 0.64 } ${ h * 0.8 } Q${ w * 0.68 } ${ h * 0.68 } ${ w * 0.73 } ${ h * 0.66 } L${ w * 0.83 } ${ h * 0.64 } Q${ w * 0.92 } ${ h * 0.66 } ${ w } ${ h * 0.6 } L${ w } ${ h }Z" fill="#07080c"/>
	<circle cx="${ lamp[ 0 ] }" cy="${ lamp[ 1 ] }" r="${ h * 0.2 }" fill="url(#g)"/>
	<g fill="#07080c"><path d="M${ lamp[ 0 ] - h * 0.026 } ${ lamp[ 1 ] + h * 0.045 } h${ h * 0.052 } l${ h * 0.016 } ${ h * 0.32 } h${ h * -0.084 }Z"/><rect x="${ lamp[ 0 ] - h * 0.04 }" y="${ lamp[ 1 ] + h * 0.034 }" width="${ h * 0.08 }" height="${ h * 0.014 }"/><path d="M${ lamp[ 0 ] - h * 0.032 } ${ lamp[ 1 ] - h * 0.032 } L${ lamp[ 0 ] } ${ lamp[ 1 ] - h * 0.08 } L${ lamp[ 0 ] + h * 0.032 } ${ lamp[ 1 ] - h * 0.032 }Z"/></g>
	<rect x="${ lamp[ 0 ] - h * 0.022 }" y="${ lamp[ 1 ] - h * 0.03 }" width="${ h * 0.044 }" height="${ h * 0.064 }" fill="#ffe2ad"/></svg>`;
}
jobs.push( [ 'theme-hero', 1920, 804, lighthouse( 1920, 804 ) ], [ 'theme-share', 1200, 630, lighthouse( 1200, 630 ) ] );

mkdirSync( join( root, 'seed/images' ), { recursive: true } );
for ( const [ name, w, h, svg ] of jobs ) {
	writeFileSync( join( work, 'a.html' ), `<!doctype html><meta charset="utf-8"><style>${ css }</style>${ svg }` );
	execFileSync( 'google-chrome-stable', [ '--headless', '--disable-gpu', '--hide-scrollbars', `--user-data-dir=${ join( work, 'p' ) }`, `--window-size=${ w },${ h }`, '--virtual-time-budget=1500', `--screenshot=${ join( work, name + '.png' ) }`, join( work, 'a.html' ) ], { stdio: 'ignore' } );
}
execFileSync( 'docker', [ 'run', '--rm', '-u', `${ process.getuid() }:${ process.getgid() }`, '-v', `${ work }:/in:ro`, '-v', `${ join( root, 'seed/images' ) }:/out`, '--entrypoint', 'php', 'wordpress:cli-3.0.1-php8.4', '-r',
	'foreach(glob("/in/*.png") as $f){$i=imagecreatefrompng($f);imagepalettetotruecolor($i);imagewebp($i,"/out/".basename($f,".png").".webp",82);}' ], { stdio: 'inherit' } );
for ( const name of [ 'hero', 'share' ] ) {
	renameSync( join( root, `seed/images/theme-${ name }.webp` ), join( root, `wp-content/themes/nocturne-theme/assets/images/${ name }.webp` ) );
}
rmSync( work, { recursive: true } );
console.log( `${ jobs.length } images written` );
