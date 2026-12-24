<?php declare( strict_types=1 );

namespace Tiparna\Config\Composer;

/**
 * Resolves the packages a project scopes from the names it gives and from Composer's record of the installed packages.
 *
 * @internal
 */
final class ScopedPackages {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Returns the directories of the named packages and of their runtime dependencies, and of the packages a name drops.
	 *
	 * Dependencies follow the require entries Composer recorded and never require-dev, so naming a library scopes what it needs at runtime.
	 *
	 * @param   string       $vendor_dir The project's Composer vendor directory.
	 * @param   list<string> $names      The packages to scope, as names or fnmatch() patterns, where a name that starts with ! drops the packages it matches.
	 *
	 * @throws  \RuntimeException Thrown when no name is given, installed.json or installed.php is unreadable, a name matches no installed package, a dependency is not installed, or a scoped package is a symbolic link.
	 * @throws  \JsonException Thrown when installed.json is not valid JSON.
	 *
	 * @return  array{scoped: array<string, string>, dropped: array<string, string>}
	 */
	public static function resolve( string $vendor_dir, array $names ): array {
		if ( array() === $names ) {
			throw new \RuntimeException( 'Name at least one package to scope.' );
		}

		$installed_file = $vendor_dir . '/composer/installed.json';
		if ( ! \is_file( $installed_file ) ) {
			throw new \RuntimeException( "Could not read '$installed_file'. Install the project's dependencies first." );
		}

		$recorded = Manifest::read( $installed_file );
		if ( ! \is_array( $recorded['packages'] ?? null ) ) {
			throw new \RuntimeException( "'$installed_file' lists no packages." );
		}

		$installed = array();
		$replacers = array();
		foreach ( $recorded['packages'] as $package ) {
			if ( \is_array( $package ) && \is_string( $package['name'] ?? null ) ) {
				$installed[ $package['name'] ] = $package;
				foreach ( \array_keys( (array) ( $package['replace'] ?? array() ) ) as $replaced ) {
					$replacers[ (string) $replaced ][] = $package['name'];
				}
			}
		}

		// Composer records every name a package or the root replaces or provides, so a requirement no installed package fills is met when it is recorded there.
		$versions_file = $vendor_dir . '/composer/installed.php';
		$versions      = \is_file( $versions_file ) ? ( static fn (): mixed => require $versions_file )() : null;
		if ( ! \is_array( $versions ) || ! \is_array( $versions['versions'] ?? null ) ) {
			throw new \RuntimeException( "Could not read '$versions_file'. Install the project's dependencies first." );
		}

		$included = array();
		$dropped  = array();
		foreach ( $names as $name ) {
			$pattern = \ltrim( $name, '!' );
			$matches = \array_values( \array_filter( \array_keys( $installed ), static fn ( string $installed_name ): bool => \fnmatch( $pattern, $installed_name ) ) );
			if ( array() === $matches ) {
				throw new \RuntimeException( "'$pattern' matches no package installed in '$vendor_dir'." );
			}

			if ( \str_starts_with( $name, '!' ) ) {
				\array_push( $dropped, ...$matches );
			} else {
				\array_push( $included, ...$matches );
			}
		}

		$scoped = array();
		$queue  = \array_values( \array_diff( $included, $dropped ) );
		while ( array() !== $queue ) {
			$name    = (string) \array_shift( $queue );
			$package = $installed[ $name ];
			if ( isset( $scoped[ $name ] ) || 'composer-plugin' === ( $package['type'] ?? '' ) ) { // Composer plugins run at build time and never ship.
				continue;
			}

			$scoped[ $name ] = $package;

			foreach ( \array_keys( (array) ( $package['require'] ?? array() ) ) as $required ) {
				$required = (string) $required;
				if ( ! \str_contains( $required, '/' ) || \in_array( $required, $dropped, true ) ) { // Platform requirements such as php and ext-json carry no vendor.
					continue;
				}

				$candidates = isset( $installed[ $required ] ) ? array( $required ) : \array_diff( $replacers[ $required ] ?? array(), $dropped );
				if ( array() === $candidates && ! isset( $versions['versions'][ $required ] ) ) {
					throw new \RuntimeException( "'$name' requires '$required', which is not installed in '$vendor_dir'." );
				}

				\array_push( $queue, ...$candidates );
			}
		}

		\ksort( $scoped );

		$directories = array(
			'scoped'  => array(),
			'dropped' => array(),
		);
		foreach ( $scoped as $name => $package ) {
			if ( 'metapackage' !== ( $package['type'] ?? '' ) ) {
				$directories['scoped'][ $name ] = self::directory( $vendor_dir, $name, $package, true );
			}
		}

		foreach ( \array_unique( $dropped ) as $name ) {
			if ( 'metapackage' !== ( $installed[ $name ]['type'] ?? '' ) ) {
				$directories['dropped'][ $name ] = self::directory( $vendor_dir, $name, $installed[ $name ], false );
			}
		}

		return $directories;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the real directory a package is installed in.
	 *
	 * @param   string                  $vendor_dir   The project's Composer vendor directory.
	 * @param   string                  $name         The package name.
	 * @param   array<array-key, mixed> $package      The package's installed.json entry.
	 * @param   bool                    $refuse_links Whether a symbolic link fails the call.
	 *
	 * @throws  \RuntimeException Thrown when the package's entry holds no path, or its directory does not exist or is a symbolic link that $refuse_links forbids.
	 *
	 * @return  string
	 */
	protected static function directory( string $vendor_dir, string $name, array $package, bool $refuse_links ): string {
		$install_path = $package['install-path'] ?? null;
		if ( ! \is_string( $install_path ) ) {
			throw new \RuntimeException( "Composer recorded no install path for '$name' in '$vendor_dir'." );
		}

		$path = $vendor_dir . '/composer/' . \rtrim( $install_path, '/' );
		if ( $refuse_links && \is_link( $path ) ) { // php-scoper reads files by their real path, which would put them outside the vendor directory.
			throw new \RuntimeException( "'$path' is a symbolic link. Install path repositories with the symlink option set to false." );
		}

		return \realpath( $path ) ?: throw new \RuntimeException( "'$name' is not installed at '$path'." );
	}

	// endregion
}
