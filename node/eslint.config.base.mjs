/**
 * Shared flat ESLint baseline for WordPress projects, whose overrides follow this array.
 */

import wordpress from '@wordpress/eslint-plugin';

export default [
	// ESLint discovers only .js, .mjs and .cjs files on its own, and the recommended config names the TypeScript ones.
	{ files: [ '**/*.jsx' ] },
	...wordpress.configs.recommended,
	...wordpress.configs[ 'test-unit' ].map( ( config ) => ( {
		...config,
		files: [
			'**/@(test|__tests__)/**/*.{js,jsx,ts,tsx,mjs,cjs,mts,cts}',
			'**/*.@(test|spec).{js,jsx,ts,tsx,mjs,cjs,mts,cts}',
		],
		ignores: [ 'tests/EndToEnd/**' ],
	} ) ),
	...wordpress.configs[ 'test-playwright' ].map( ( config ) => ( {
		...config,
		files: [ 'tests/EndToEnd/**' ],
	} ) ),
	{
		rules: {
			'no-console': [ 'error', { allow: [ 'warn', 'error' ] } ],
		},
	},
	{
		ignores: [
			'vendor/**',
			'vendor-prefixed/**',
			'**/build/**',
			'**/*.min.js',
		],
	},
];
