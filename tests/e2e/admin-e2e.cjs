// GPL-2.0-or-later. Static Admin E2E coverage (part of #607). Disposable local site only.
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const { chromium } = require( 'playwright' );

const active = 'pcp-e2e-fixture/pcp-e2e-fixture.php';
const inactive = 'inactive-fixture/load.php';
const expectedCode = 'WordPress.Security.EscapeOutput.OutputNotEscaped';
const runtime = [
	'enqueued_scripts_size',
	'enqueued_styles_size',
	'enqueued_styles_scope',
	'enqueued_scripts_scope',
	'non_blocking_scripts',
	'example_runtime',
];
const actions = {
	get: 'plugin_check_get_checks_to_run',
	setup: 'plugin_check_set_up_environment',
	run: 'plugin_check_run_checks',
	cleanup: 'plugin_check_clean_up_environment',
};
const opts = { 'include-experimental': '0', 'use-ai': '0', 'use-pcpignore': '0' };
const base = new URL( process.env.PCP_WP_URL || 'http://localhost:9430' );
assert.ok( [ '127.0.0.1', 'localhost', '[::1]' ].includes( base.hostname ) &&
	[ 'http:', 'https:' ].includes( base.protocol ) && base.pathname === '/' &&
	! base.username && ! base.password && ! base.search && ! base.hash, 'Disposable loopback WordPress root required.' );
assert.ok( process.env.PCP_WP_USER && process.env.PCP_WP_PASSWORD, 'Set test-instance credentials via environment.' );
const report = { cases: [] };
const logPath = process.env.PCP_E2E_LOG || 'e2e-results.json';
function save() {
	fs.writeFileSync( logPath, JSON.stringify( report, null, 2 ) + '\n' );
}
function findings( data ) {
	const items = [];
	for ( const kind of [ 'errors', 'warnings' ] ) {
		const tree = data?.[ kind ];
		assert.ok( tree && typeof tree === 'object', 'Missing result tree: ' + kind );
		for ( const [ file, lines ] of Object.entries( tree ) ) {
			for ( const [ line, columns ] of Object.entries( lines ) ) {
				for ( const [ column, entries ] of Object.entries( columns ) ) {
					assert.ok( Array.isArray( entries ) );
					for ( const entry of entries ) {
						assert.equal( typeof entry.code, 'string' );
						items.push( { file, line, column, code: entry.code, kind } );
					}
				}
			}
		}
	}
	return items;
}
function formRecord( form, status, data ) {
	const action = form.get( 'action' );
	const item = {
		action, status, success: data?.success === true,
		responseShape: data === null ? "null" : typeof data,
		primitiveResponse: typeof data === "number" || typeof data === "boolean" ? data : undefined,
		noncePresent: Boolean( form.get( 'nonce' ) ),
		plugin: form.get( 'plugin' ), checks: form.getAll( 'checks[]' ),
		categories: form.getAll( 'categories[]' ), types: form.getAll( 'types[]' ),
		options: Object.fromEntries( Object.keys( opts ).map( ( key ) => [ key, form.get( key ) ] ) ),
		message: data?.data?.message,
		errorDetails: Array.isArray( data?.data ) ? data.data.map( ( entry ) => ( { code: entry.code, message: entry.message } ) ) : undefined,
		scheduled: data?.data?.checks,
		responseKeys: data?.data && Object.keys( data.data ),
	};
	if ( action === actions.run && item.success ) {
		item.findings = findings( data.data );
	}
	return item;
}
function requireSuccess( r ) {
	assert.ok( r.status >= 200 && r.status < 300 && r.success, JSON.stringify( r ).slice( 0, 1800 ) );
	assert.ok( r.noncePresent );
}
async function main() {
	const browser = await chromium.launch( { headless: true, ...( process.env.CHROMIUM_EXECUTABLE ? { executablePath: process.env.CHROMIUM_EXECUTABLE } : {} ) } );
	const page = await browser.newPage( { serviceWorkers: 'block' } );
	await page.route( '**/*', ( route ) => new URL( route.request().url() ).origin === base.origin ? route.continue() : route.abort() );
	page.setDefaultTimeout( 30000 );
	try {
		await page.goto( new URL( '/wp-login.php', base ).href );
		await page.locator( '#user_login' ).fill( process.env.PCP_WP_USER );
		await page.locator( '#user_pass' ).fill( process.env.PCP_WP_PASSWORD );
		await Promise.all( [
			page.waitForURL( ( url ) => url.origin === base.origin && url.pathname.includes( '/wp-admin/' ) ),
			page.locator( '#wp-submit' ).click(),
		] );
		const admin = new URL( '/wp-admin/tools.php?page=plugin-check', base ).href;
		await page.goto( admin );
		const select = page.locator( '#plugin-check__plugins-dropdown' );
		await select.waitFor();
		const button = page.locator( '#plugin-check__submit' );
		const result = page.locator( '#plugin-check__results' );
		const clientError = page.locator( '#plugin-check__client-error' );
		const exportControls = page.locator( '#plugin-check__export-controls' );
		const categoryBoxes = page.locator( 'input[name=categories]' );
		const requests = [];
		page.on( 'request', ( req ) => {
			const url = new URL( req.url() );
			if ( url.origin === base.origin && url.pathname.endsWith( '/wp-admin/admin-ajax.php' ) && req.method() === 'POST' ) {
				requests.push( req );
			}
		} );
		async function api( action, fields = {}, nonceOverride ) {
			const nonce = nonceOverride ?? await page.evaluate( () => PLUGIN_CHECK.nonce );
			const form = new URLSearchParams( { action, nonce, ...opts } );
			for ( const [ key, value ] of Object.entries( fields ) ) {
				if ( Array.isArray( value ) ) {
					for ( const entry of value ) form.append( key + '[]', entry );
				} else {
					form.set( key, value );
				}
			}
			const response = await page.request.post( new URL( '/wp-admin/admin-ajax.php', base ).href, {
				data: form.toString(),
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				maxRedirects: 0,
				timeout: 90000,
			} );
			let data;
			let parseFailure;
			try { data = await response.json(); } catch {
				const body = await response.text();
				const i = body.lastIndexOf( '{"success":false' );
				if ( i >= 0 ) {
					try { data = JSON.parse( body.slice( i ) ); } catch {}
				}
				parseFailure = { length: body.length, containsHtml: /<[^>]+>/.test( body ), containsJsonError: i >= 0,
					knownMessages: [ 'Error establishing a database connection', 'Internal Server Error', 'There has been a critical error on this website', 'Fatal error', 'database is locked', 'WordPress database error', 'No such table', 'Error selecting database' ].filter( ( message ) => body.toLowerCase().includes( message.toLowerCase() ) ) };
			}
			const record = formRecord( form, response.status(), data );
			if ( parseFailure ) record.parseFailure = parseFailure;
			return record;
		}
		async function clean() {
			const r = await api( actions.cleanup );
			requireSuccess( r );
			return r;
		}
		async function runCase( name, fn ) {
			if ( process.env.PCP_E2E_CASE && ! name.includes( process.env.PCP_E2E_CASE ) ) return;
			const item = { name, pass: false, evidence: [] };
			report.cases.push( item );
			try {
				await fn( item );
				item.pass = true;

			} catch ( error ) {
				item.error = error.message;

			} finally {
				try { item.cleanup = await clean(); } catch ( error ) { item.cleanupError = error.message; item.pass = false; }
				console.log( ( item.pass ? 'PASS: ' : 'FAIL: ' ) + name + ( item.pass ? '' : ': ' + ( item.error || item.cleanupError || '' ).slice( 0, 700 ) ) );
				save();
			}
		}
		async function uiScan( item, plugin, categories, reload = true ) {
			if ( reload ) await page.goto( admin );
			await select.selectOption( plugin );
			for ( const box of await categoryBoxes.all() ) {
				await box.setChecked( categories === 'all' || categories.includes( await box.getAttribute( 'value' ) ) );
			}
			for ( const box of await page.locator( 'input[name=types]' ).all() ) await box.check();
			for ( const option of Object.keys( opts ) ) {
				const box = page.locator( '#plugin-check__' + option );
				if ( await box.count() ) await box.uncheck();
			}
			const start = requests.length;
			await button.click();
			await page.waitForFunction( () => ! document.querySelector( '#plugin-check__submit' ).disabled, undefined, { timeout: 240000 } );
			const forms = [];
			for ( const req of requests.slice( start ) ) {
				const type = req.headers()[ 'content-type' ];
				const buf = req.postDataBuffer();
				if ( ! buf || ! type || ! /^(multipart\/form-data|application\/x-www-form-urlencoded)(?:;|$)/i.test( type ) ) continue;
				const form = await new Response( buf, { headers: { 'Content-Type': type } } ).formData();
				if ( ! Object.values( actions ).includes( form.get( 'action' ) ) ) continue;
				const resp = await req.response();
				let data = null;
				try { data = await resp?.json(); } catch {}
				forms.push( formRecord( form, resp?.status() || 0, data ) );
			}
			item.evidence = forms;
			item.ui = { complete: await result.getByText( /Checks complete\./ ).isVisible(), clientError: await clientError.isVisible(), exportVisible: await exportControls.isVisible() };
			item.ui.codes = ( await result.locator( 'td[data-label="Code"]' ).allTextContents() ).map( ( s ) => s.trim() );
			save();
			assert.ok( forms.length >= 4, 'Discovery/setup/scan/cleanup expected.' );
			forms.forEach( requireSuccess );
			assert.deepEqual( [ forms[ 0 ].action, forms[ 1 ].action, forms.at( -1 ).action ], [ actions.get, actions.setup, actions.cleanup ] );
			const scheduled = forms[ 0 ].scheduled;
			assert.ok( scheduled?.length && new Set( scheduled ).size === scheduled.length );
			assert.deepEqual( forms[ 1 ].checks, scheduled );
			assert.deepEqual( forms.slice( 2, -1 ).map( ( r ) => { assert.equal( r.action, actions.run ); assert.equal( r.checks.length, 1 ); return r.checks[ 0 ]; } ), scheduled );
			assert.ok( item.ui.complete && ! item.ui.clientError && item.ui.exportVisible, 'Completed results and exports required.' );
			return forms;
		}
		await runCase( 'inactive plugin UI security scan', async ( item ) => {
			const forms = await uiScan( item, inactive, [ 'security' ] );
			assert.ok( forms[ 0 ].scheduled.includes( 'late_escaping' ) );
			assert.ok( item.ui.codes.includes( expectedCode ) );
			const exportButton = exportControls.locator( '[data-export-format="json"]' );
			const [ download ] = await Promise.all( [
				page.waitForEvent( 'download' ),
				exportButton.click(),
			] );
			assert.equal( await download.failure(), null );
			assert.match( download.suggestedFilename(), /\.json$/ );
			const payload = JSON.parse( fs.readFileSync( await download.path(), 'utf8' ) );
			assert.ok( payload.results && typeof payload.results === 'object' );
			const exported = Object.values( payload.results ).flat();
			assert.ok( exported.some( ( finding ) => finding.code === expectedCode ), 'Expected finding in downloaded JSON.' );
			item.export = { format: 'json', matchedFinding: expectedCode };
		} );
		await runCase( 'explicit add-on static check without runtime setup', async ( item ) => {
			const fields = { plugin: active, checks: [ 'example_static' ] };
			for ( const [ action, extra ] of [ [ actions.get, {} ], [ actions.setup, {} ], [ actions.run, { types: [ 'error', 'warning' ] } ] ] ) {
				const r = await api( action, { ...fields, ...extra } );
				item.evidence.push( r ); save(); requireSuccess( r );
				if ( action === actions.get ) assert.deepEqual( r.scheduled, fields.checks );
				if ( action === actions.run ) assert.ok( r.findings.some( ( x ) => x.code === 'prohibited_text_detected' ) );
			}
		} );
		await runCase( 'inactive plugin add-on category UI', async ( item ) => {
			const forms = await uiScan( item, inactive, [ 'new_category' ] );
			assert.deepEqual( forms[ 0 ].scheduled, [ 'example_static' ] );
			assert.ok( item.ui.codes.includes( 'prohibited_text_detected' ) );
		} );
		await runCase( 'invalid nonce rejected', async ( item ) => {
			const r = await api( actions.get, { plugin: inactive, categories: [ 'security' ] }, 'invalid' );
			item.evidence.push( r );
			assert.equal( r.status, 403 ); assert.equal( r.success, false );
			assert.ok( r.errorDetails?.some( ( e ) => e.code === 'invalid-nonce' ) || r.primitiveResponse === -1, 'Expected nonce rejection evidence.' );
		} );
		await runCase( 'invalid check rejected', async ( item ) => {
			const r = await api( actions.get, { plugin: inactive, checks: [ 'invalid-e2e-check' ] } );
			item.evidence.push( r );
			assert.equal( r.status, 403 ); assert.equal( r.success, false );
			assert.ok( r.errorDetails?.some( ( e ) => e.code === 'invalid-checks' ), 'Expected invalid-checks error.' );
		} );
		await runCase( 'inactive target discovery omits runtime checks', async ( item ) => {
			const r = await api( actions.get, { plugin: inactive } );
			item.evidence.push( r ); requireSuccess( r );
			assert.ok( r.scheduled.includes( 'late_escaping' ) );
			assert.ok( runtime.every( ( slug ) => ! r.scheduled.includes( slug ) ) );
		} );
		await runCase( 'repeat inactive UI scan after other cases', async ( item ) => {
			await uiScan( item, inactive, [ 'security' ] );
			assert.ok( item.ui.codes.includes( expectedCode ) );
			const first = { evidence: item.evidence, ui: item.ui };
			await uiScan( item, inactive, [ 'security' ], false );
			item.firstScan = first;
			assert.deepEqual( item.ui.codes.slice().sort(), first.ui.codes.slice().sort() );
			assert.deepEqual( item.evidence[ 0 ].scheduled, first.evidence[ 0 ].scheduled );
			assert.ok( item.ui.codes.includes( expectedCode ) );
		} );
	} finally {
		await browser.close(); save();
	}
	report.passed = report.cases.filter( ( x ) => x.pass ).length;
	report.failed = report.cases.length - report.passed;
	assert.ok( report.cases.length > 0, 'No E2E cases matched.' );
	save();
	if ( report.failed ) process.exitCode = 1;
}
main().catch( ( error ) => { report.fatal = error.message; save(); console.error( error.message ); process.exitCode = 1; } );
