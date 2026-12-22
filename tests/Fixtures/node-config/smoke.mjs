/**
 * Load-smokes the four shared Node baselines against the installed toolchain —
 * the only behavioral check these exports get before a consumer's CI does.
 * Run from the repo root (`npm run lint:config`).
 */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { resolve } from 'node:path';
import { test } from 'node:test';
import { pathToFileURL } from 'node:url';

const require = createRequire( import.meta.url );
// Consumers lint through `wp-scripts`, which runs the ESLint and Stylelint @wordpress/scripts depends on; a
// bare `eslint` import resolves the older copy npm hoists for the ESLint plugins' peer ranges.
const scriptsRequire = createRequire(
	require.resolve( '@wordpress/scripts/package.json' )
);
const { ESLint } = scriptsRequire( 'eslint' );

test( 'eslint.config.base.mjs', async () => {
	const base = await import(
		pathToFileURL( resolve( 'node/eslint.config.base.mjs' ) )
	);
	assert.ok(
		Array.isArray( base.default ) && 0 < base.default.length,
		'did not export a non-empty flat-config array'
	);

	// Lint one probe per config scope so a broken rule or plugin reference in ANY entry surfaces
	// here rather than only in a consumer's CI: an ESLint flat-config entry with a `files` glob
	// is applied (and its rules resolved) only to a matching path, so cover the unscoped
	// baseline plus the test-unit and test-playwright globs.
	const eslint = new ESLint( {
		overrideConfigFile: resolve( 'node/eslint.config.base.mjs' ),
	} );
	const scopedProbePaths = [
		'tests/Fixtures/node-config/probe.js', // recommended baseline (unscoped rules)
		'tests/Fixtures/node-config/probe.ts', // TS recommended entries (ts/tsx/mts/cts)
		'tests/Fixtures/node-config/probe.tsx',
		'tests/Fixtures/node-config/probe.mts',
		'tests/Fixtures/node-config/probe.cts',
		'tests/Fixtures/node-config/probe.jsx', // the .jsx files entry
		'tests/Fixtures/node-config/probe.test.js', // test-unit files glob
		'tests/EndToEnd/probe.js', // test-playwright files glob
	];
	for ( const probePath of scopedProbePaths ) {
		await eslint.lintText( 'const probe = 42;\n', {
			filePath: resolve( probePath ),
		} );
	}

	// The test-unit glob is extension-scoped, so every script extension the base lints must
	// still get the test-unit rules, while a test snapshot or a JSON fixture must not be linted at all.
	for ( const extension of [
		'js',
		'jsx',
		'ts',
		'tsx',
		'mjs',
		'cjs',
		'mts',
		'cts',
	] ) {
		const config = await eslint.calculateConfigForFile(
			resolve( `tests/Fixtures/node-config/probe.test.${ extension }` )
		);
		assert.ok(
			config?.rules?.[ 'vitest/expect-expect' ],
			`probe.test.${ extension } does not get the test-unit rules`
		);
	}
	for ( const path of [
		'tests/Fixtures/node-config/probe.jsx',
		'tests/Fixtures/node-config/probe.spec.ts',
		'tests/Fixtures/node-config/__tests__/probe.ts',
		'tests/Fixtures/node-config/test/probe.ts',
	] ) {
		const config = await eslint.calculateConfigForFile( resolve( path ) );
		assert.ok( config, `${ path } is not linted` );
		assert.ok(
			path.endsWith( '.jsx' ) || config.rules?.[ 'vitest/expect-expect' ],
			`${ path } does not get the test-unit rules`
		);
	}
	for ( const name of [ 'probe.test.js.snap', 'probe.test.json' ] ) {
		const config = await eslint.calculateConfigForFile(
			resolve( `tests/Fixtures/node-config/${ name }` )
		);
		assert.equal( config, undefined, `${ name } is linted as a script` );
	}

	// A Playwright spec matches the test-unit suffixes too, so only its folder keeps the unit-test rules away.
	for ( const path of [
		'tests/EndToEnd/probe.js',
		'tests/EndToEnd/probe.spec.ts',
	] ) {
		const e2e = await eslint.calculateConfigForFile( resolve( path ) );
		// A rule a config switches off stays in the calculated config, and eslint-config-prettier switches off every plugin's formatting rules.
		const rules = Object.entries( e2e?.rules ?? {} )
			.filter( ( [ , [ severity ] ] ) => 0 !== severity )
			.map( ( [ rule ] ) => rule );
		assert.ok(
			rules.some( ( rule ) => rule.startsWith( 'playwright/' ) ),
			`${ path } does not get the Playwright rules`
		);
		assert.ok(
			! rules.some( ( rule ) => rule.startsWith( 'vitest/' ) ),
			`${ path } gets the test-unit rules`
		);
	}
	for ( const path of [
		'build/x.js',
		'node_modules/x.js',
		'vendor/x.js',
		'vendor-prefixed/x.js',
	] ) {
		assert.ok(
			await eslint.isPathIgnored( resolve( path ) ),
			`${ path } is linted`
		);
	}

	const [ consoleResult ] = await eslint.lintText( 'console.log( 1 );\n', {
		filePath: resolve( 'tests/Fixtures/node-config/probe.js' ),
	} );
	assert.ok(
		consoleResult.messages.some(
			( message ) =>
				'no-console' === message.ruleId && 2 === message.severity
		),
		'console.log does not fail the lint'
	);
} );

test( 'stylelint.config.base.js', async () => {
	const config = JSON.parse(
		execFileSync(
			'./node_modules/.bin/stylelint',
			[
				'--print-config',
				'tests/Fixtures/node-config/probe.css',
				'--config',
				'node/stylelint.config.base.js',
			],
			{ stdio: 'pipe', encoding: 'utf8' }
		)
	);
	for ( const flag of [
		'reportDescriptionlessDisables',
		'reportInvalidScopeDisables',
		'reportNeedlessDisables',
		'reportUnscopedDisables',
	] ) {
		assert.equal( config[ flag ], true, `${ flag } is not enabled` );
	}
	assert.ok(
		! config.rules[ 'selector-class-pattern' ],
		'selector-class-pattern is not turned off'
	);
	assert.ok(
		config.rules[ 'font-weight-notation' ],
		'@wordpress/stylelint-config is not extended'
	);
	assert.ok(
		config.rules[ '@stylistic/scss/indentation' ],
		'the stylistic SCSS preset is not extended'
	);

	// A consumer spreads the base into its root config, which reads ignoreFiles from the project root.
	const { default: stylelint } = await import(
		pathToFileURL( scriptsRequire.resolve( 'stylelint' ) )
	);
	for ( const path of [
		'build/x.css',
		'vendor/x.css',
		'vendor-prefixed/x.css',
	] ) {
		const { results } = await stylelint.lint( {
			code: 'a {}\n',
			codeFilename: resolve( path ),
			config: require( resolve( 'node/stylelint.config.base.js' ) ),
		} );
		assert.ok( results[ 0 ]?.ignored, `${ path } is linted` );
	}
} );

test( 'tsconfig.base.json', () => {
	const project = [ '-p', 'tests/Fixtures/node-config/tsconfig.json' ];
	// The base's noEmit stands in for the flag, so compiling the probe writes no JavaScript.
	execFileSync( './node_modules/.bin/tsc', project, {
		stdio: 'pipe',
		encoding: 'utf8',
	} );
	const emitted = existsSync( 'tests/Fixtures/node-config/probe.js' );
	if ( emitted ) {
		rmSync( 'tests/Fixtures/node-config/probe.js' );
	}
	assert.ok( ! emitted, 'tsc emitted probe.js' );
	const options = JSON.parse(
		execFileSync(
			'./node_modules/.bin/tsc',
			[ '--showConfig', ...project ],
			{
				stdio: 'pipe',
				encoding: 'utf8',
			}
		)
	).compilerOptions;
	const deltas = {
		jsx: 'react-jsx',
		noImplicitReturns: true,
		noFallthroughCasesInSwitch: true,
		skipLibCheck: true,
		isolatedModules: true,
		resolveJsonModule: true,
		noEmit: true,
	};
	for ( const [ option, value ] of Object.entries( deltas ) ) {
		assert.equal(
			options[ option ],
			value,
			`${ option } is ${ options[ option ] }`
		);
	}
} );

test( 'playwright.config.base.js', () => {
	// The @wordpress/scripts config reads both variables only while it is being required, so these
	// assertions catch a require moved to module scope, which pins every consumer to port 8889.
	const config = require( resolve( 'node/playwright.config.base.js' ) )( {
		port: 9999,
	} );
	assert.ok(
		config.use.baseURL.includes( '9999' ),
		`port did not reach use.baseURL (got ${ config.use.baseURL })`
	);
	assert.equal(
		config.webServer.port,
		'9999',
		`port did not reach webServer.port (got ${ config.webServer.port })`
	);
	assert.equal(
		config.webServer,
		require( '@wordpress/scripts/config/playwright.config.js' ).webServer,
		'webServer is not the @wordpress/scripts one'
	);
	assert.ok(
		config.outputDir.startsWith( 'tests/.cache/artifacts' ),
		`outputDir is ${ config.outputDir }`
	);
	assert.equal(
		config.testDir,
		'tests/EndToEnd',
		`testDir is ${ config.testDir }`
	);
} );
