/**
 * Spread this base into the consumer's root config, since extends drops ignoreFiles.
 */

module.exports = {
	extends: [ '@wordpress/stylelint-config/scss-stylistic' ],
	ignoreFiles: [
		'vendor/**',
		'vendor-prefixed/**',
		'**/build/**',
		'**/*.min.css',
	],
	reportDescriptionlessDisables: true,
	reportInvalidScopeDisables: true,
	reportNeedlessDisables: true,
	reportUnscopedDisables: true,
	rules: {
		'selector-class-pattern': null,
	},
};
