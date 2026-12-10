// A stand-in CRM for development. Never deploy this.
import { createHmac, timingSafeEqual } from 'node:crypto';
import { appendFileSync, existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';

const SECRET = process.env.NOCTURNE_CRM_SECRET;
const FILE = '/tmp/leads.jsonl';
const MAX_AGE = 300; // Seconds before a request counts as a replay.
if ( ! SECRET ) {
	throw new Error( 'NOCTURNE_CRM_SECRET is not set' );
}

let failing = false;
let log = [];
const leads = existsSync( FILE ) ? readFileSync( FILE, 'utf8' ).split( '\n' ).filter( Boolean ).map( JSON.parse ) : [];
const seen = new Set( leads.map( ( l ) => l.key ) );

const esc = ( s ) => String( s ).replace( /[&<>"']/g, ( c ) => `&#${ c.charCodeAt( 0 ) };` );
const note = ( text ) => { log = [ `${ new Date().toISOString().slice( 11, 19 ) } ${ text }`, ...log ].slice( 0, 20 ); console.log( text ); };

function verify( headers, body ) {
	const time = headers[ 'x-nocturne-timestamp' ] ?? '';
	if ( ! /^\d{10}$/.test( time ) || Math.abs( Date.now() / 1000 - Number( time ) ) > MAX_AGE ) {
		return 'timestamp is missing or too old';
	}
	const expected = Buffer.from( 'v1=' + createHmac( 'sha256', SECRET ).update( `${ time }.` ).update( body ).digest( 'hex' ) );
	const given = Buffer.from( headers[ 'x-nocturne-signature' ] ?? '' );
	return given.length === expected.length && timingSafeEqual( given, expected ) ? '' : 'signature does not match';
}

function page() {
	const rows = leads.slice( -50 ).reverse().map( ( l ) => `<tr><td>${ esc( l.at ) }</td><td><pre>${ esc( JSON.stringify( l.lead, null, 1 ) ) }</pre></td></tr>` ).join( '' );
	return `<!doctype html><html lang="en"><meta charset="utf-8"><meta http-equiv="refresh" content="5"><title>Mock CRM</title>
<style>body{font:16px system-ui;max-width:60rem;margin:2rem auto;padding:0 1rem}td{vertical-align:top;border-top:1px solid #ccc;padding:.5rem}pre{margin:0;white-space:pre-wrap}</style>
<h1>Mock CRM</h1><p>Status: <strong>${ failing ? 'failing on purpose (HTTP 500)' : 'working' }</strong></p>
<form method="post" action="/mode"><button>${ failing ? 'Start working' : 'Start failing' }</button></form>
<h2>Leads received: ${ leads.length }</h2><table>${ rows }</table><h2>Activity</h2><pre>${ esc( log.join( '\n' ) ) }</pre>`;
}

createServer( ( req, res ) => {
	const send = ( code, body = '', type = 'application/json' ) => { res.writeHead( code, { 'content-type': `${ type }; charset=utf-8`, 'x-content-type-options': 'nosniff' } ); res.end( body ); };
	const chunks = [];
	let size = 0;
	req.on( 'data', ( c ) => { size += c.length; size > 65536 ? req.destroy() : chunks.push( c ); } );
	req.on( 'end', () => {
		const body = Buffer.concat( chunks );
		if ( req.method === 'GET' && req.url === '/' ) { return send( 200, page(), 'text/html' ); }
		if ( req.method === 'GET' && req.url === '/health' ) { return send( 200, '{}' ); }
		if ( req.method === 'GET' && req.url === '/leads' ) { return send( 200, JSON.stringify( leads ) ); }
		if ( req.method === 'POST' && req.url === '/mode' ) {
			if ( ( req.headers[ 'sec-fetch-site' ] ?? 'none' ) === 'cross-site' ) { return send( 403 ); }
			failing = ! failing;
			note( failing ? 'set to fail' : 'set to work' );
			res.writeHead( 303, { location: '/' } );
			return res.end();
		}
		if ( req.method !== 'POST' || req.url !== '/leads' ) { return send( 404 ); }

		const problem = verify( req.headers, body );
		if ( problem ) { note( `401 ${ problem }` ); return send( 401, JSON.stringify( { error: problem } ) ); }
		if ( failing ) { note( '500 failing on purpose' ); return send( 500 ); }

		const key = req.headers[ 'idempotency-key' ] ?? '';
		if ( seen.has( key ) ) { note( `200 duplicate ${ key }` ); return send( 200, '{"duplicate":true}' ); }
		let lead;
		try { lead = JSON.parse( body ); } catch { return send( 400 ); }
		if ( lead.test ) { note( '200 test message' ); return send( 200, '{"test":true}' ); }
		seen.add( key );
		const entry = { at: new Date().toISOString(), key, lead };
		leads.push( entry );
		appendFileSync( FILE, JSON.stringify( entry ) + '\n' );
		note( `201 lead ${ key }` );
		send( 201, '{}' );
	} );
} ).listen( 8080, () => console.log( 'Mock CRM ready' ) );
