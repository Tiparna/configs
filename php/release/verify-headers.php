<?php declare( strict_types=1 );

/**
 * Fails the release when a header of the main plugin file is below what the packages the plugin ships require.
 *
 * The release workflow runs this file in the plugin's directory on the plugin's own PHP version, so its syntax stays at PHP 7.4.
 */

use Composer\Semver\VersionParser;

require __DIR__ . '/vendor/autoload.php';

$entry_file = (string) getenv( 'ENTRY_FILE' );
$source     = (string) file_get_contents( $entry_file );
$header     = static fn ( string $name ): string => 1 === preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':[ \t]*(.*?)[ \t]*$/mi', $source, $match ) ? $match[1] : '';
// Three numeric segments, so version_compare() reads 8.5 and 8.5.0 alike.
$normalize = static fn ( string $version ): string => implode( '.', array_pad( array_slice( array_map( 'intval', explode( '.', $version ) ), 0, 3 ), 3, 0 ) );

// The project's own manifest states the floor of the plugin's code, and scoped packages ship from vendor-prefixed/ although Composer counts them as development packages.
$packages = array( json_decode( (string) file_get_contents( 'composer.json' ), true ) );

$installed_file = getenv( 'VENDOR_DIR' ) . '/composer/installed.json';
if ( is_file( $installed_file ) ) {
	/**
	 * The packages of Composer's vendor directory, with the names of the development ones.
	 *
	 * @var array{packages: list<array{name: string}>, dev-package-names?: list<string>} $installed
	 */
	$installed = json_decode( (string) file_get_contents( $installed_file ), true );
	foreach ( $installed['packages'] as $package ) {
		if ( ! in_array( $package['name'], $installed['dev-package-names'] ?? array(), true ) ) {
			$packages[] = $package;
		}
	}
}

foreach ( glob( 'vendor-prefixed/*/*/composer.json' ) ?: array() as $manifest ) {
	$packages[] = json_decode( (string) file_get_contents( $manifest ), true );
}

$errors  = array();
$floors  = array(
	'Requires PHP'         => array(),
	'Requires at least'    => array(),
	'WC requires at least' => array(),
);
$plugins = array();
/**
 * The manifest of one package.
 *
 * @var array{name?: string, require?: array<string, string>, extra?: array<string, mixed>} $package
 */
foreach ( $packages as $package ) {
	$name = $package['name'] ?? '(unnamed)';
	if ( isset( $package['require']['php'] ) ) {
		try {
			$floors['Requires PHP'][ $name ] = $normalize( ( new VersionParser() )->parseConstraints( $package['require']['php'] )->getLowerBound()->getVersion() );
		} catch ( UnexpectedValueException $exception ) {
			$errors[] = "Cannot read the PHP constraint '{$package['require']['php']}' of $name.";
		}
	}

	if ( is_string( $package['extra']['requires-wp'] ?? null ) ) {
		$floors['Requires at least'][ $name ] = $normalize( $package['extra']['requires-wp'] );
	}

	if ( is_string( $package['extra']['requires-wc'] ?? null ) ) {
		$floors['WC requires at least'][ $name ] = $normalize( $package['extra']['requires-wc'] );
	}

	foreach ( array_filter( (array) ( $package['extra']['requires-plugins'] ?? array() ), 'is_string' ) as $slug ) {
		$plugins[ $slug ][] = $name;
	}
}

foreach ( $floors as $header_name => $bounds ) {
	$declared = $header( $header_name );
	$needs    = array();
	foreach ( $bounds as $package => $bound ) {
		if ( version_compare( $bound, $normalize( $declared ), '>' ) ) {
			$needs[] = "$package ($bound)";
		}
	}

	if ( array() !== $needs ) {
		$errors[] = "$entry_file $header_name '$declared' is below what shipped packages require: " . implode( ', ', $needs ) . '.';
	}
}

$declared_plugins = array_map( 'trim', explode( ',', $header( 'Requires Plugins' ) ) );
foreach ( array_diff_key( $plugins, array_flip( $declared_plugins ) ) as $slug => $names ) {
	$errors[] = "$entry_file Requires Plugins lacks '$slug', which " . implode( ', ', $names ) . ' requires.';
}

foreach ( $errors as $error ) {
	echo "::error::$error\n";
}

if ( array() !== $errors ) {
	exit( 1 );
}
