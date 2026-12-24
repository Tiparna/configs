<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Tiparna\Config\Composer\ScopedPackages;
use Tiparna\Config\Tests\Support\RecordsInstalledPackagesTrait;

#[CoversClass( ScopedPackages::class )]
final class ScopedPackagesTest extends TestCase {
	use RecordsInstalledPackagesTrait;

	protected string $vendor_dir = '';

	#[After]
	protected function remove_vendor_dir(): void {
		new Filesystem()->remove( \dirname( $this->vendor_dir ) );
	}

	#[DataProvider( 'provide_links_composer_resolved' )]
	public function test_dependencies_follow_the_links_composer_resolved( array $packages, array $root_links, array $scoped ): void {
		$this->install( $packages, $root_links );

		self::assertSame( $scoped, \array_keys( ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app' ) )['scoped'] ) );
	}

	public static function provide_links_composer_resolved(): array {
		return array(
			'replaced-dependency'          => array(
				array(
					self::package(
						'acme/app',
						array(
							'require' => array(
								'php'           => '>=8.1',
								'acme/upstream' => '*',
							),
						)
					),
					self::package( 'acme/fork', array( 'replace' => array( 'acme/upstream' => '*' ) ) ),
				),
				array(),
				array( 'acme/app', 'acme/fork' ),
			),
			'provided-virtual-package'     => array(
				array(
					self::package( 'acme/app', array( 'require' => array( 'acme/logger-implementation' => '*' ) ) ),
					self::package( 'acme/adapter', array( 'provide' => array( 'acme/logger-implementation' => '1.0' ) ) ),
				),
				array(),
				array( 'acme/app' ),
			),
			'composer-plugin-dependency'   => array(
				array(
					self::package(
						'acme/app',
						array(
							'require' => array(
								'acme/installer' => '*',
								'acme/loader'    => '*',
							),
						)
					),
					self::package( 'acme/installer', array( 'type' => 'composer-plugin' ) ),
					self::package( 'acme/loader' ),
				),
				array(),
				array( 'acme/app', 'acme/loader' ),
			),
			'metapackage-dependency'       => array(
				array(
					self::package( 'acme/app', array( 'require' => array( 'acme/bundle' => '*' ) ) ),
					self::package(
						'acme/bundle',
						array(
							'type'    => 'metapackage',
							'require' => array( 'acme/loader' => '*' ),
						)
					),
					self::package( 'acme/loader' ),
				),
				array(),
				array( 'acme/app', 'acme/loader' ),
			),
			'dependency-the-root-replaces' => array(
				array( self::package( 'acme/app', array( 'require' => array( 'acme/polyfill' => '*' ) ) ) ),
				array( 'replace' => array( 'acme/polyfill' => '*' ) ),
				array( 'acme/app' ),
			),
			'virtual-the-root-provides'    => array(
				array( self::package( 'acme/app', array( 'require' => array( 'acme/cache-implementation' => '*' ) ) ) ),
				array( 'provide' => array( 'acme/cache-implementation' => '1.0' ) ),
				array( 'acme/app' ),
			),
		);
	}

	public function test_a_dropped_name_keeps_a_package_a_pattern_matches_unscoped(): void {
		$this->install( array( self::package( 'acme/app' ), self::package( 'acme/polyfill' ) ), array() );

		$directories = ScopedPackages::resolve( $this->vendor_dir, array( 'acme/*', '!acme/polyfill' ) );

		self::assertSame( array( 'acme/app' ), \array_keys( $directories['scoped'] ) );
		self::assertSame( array( 'acme/polyfill' ), \array_keys( $directories['dropped'] ) );
	}

	public function test_a_dropped_package_stays_unscoped_under_a_name_it_replaces(): void {
		$this->install(
			array(
				self::package( 'acme/app', array( 'require' => array( 'acme/upstream' => '*' ) ) ),
				self::package( 'acme/fork', array( 'replace' => array( 'acme/upstream' => '*' ) ) ),
			),
			array()
		);

		self::assertSame( array( 'acme/app' ), \array_keys( ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app', '!acme/fork' ) )['scoped'] ) );
	}

	public function test_a_dropped_metapackage_has_no_directory(): void {
		$metapackage = self::package(
			'acme/bundle',
			array(
				'type'         => 'metapackage',
				'install-path' => null,
			)
		);
		$this->install( array( self::package( 'acme/app' ), $metapackage ), array() );

		self::assertSame( array(), ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app', '!acme/bundle' ) )['dropped'] );
	}

	public function test_a_dropped_package_can_be_a_symbolic_link(): void {
		$this->install( array( self::package( 'acme/app' ), self::package( 'acme/polyfill' ) ), array() );
		$source = \dirname( $this->vendor_dir ) . '/polyfill';
		\rename( $this->vendor_dir . '/acme/polyfill', $source );
		\symlink( $source, $this->vendor_dir . '/acme/polyfill' );

		self::assertSame( array( 'acme/polyfill' => $source ), ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app', '!acme/polyfill' ) )['dropped'] );
	}

	#[DataProvider( 'provide_packages_without_a_directory' )]
	public function test_a_package_without_a_directory_fails( array $links, string $message ): void {
		$this->install( array( self::package( 'acme/app', $links ) ), array() );
		\rmdir( $this->vendor_dir . '/acme/app' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( $message );

		ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app' ) );
	}

	public static function provide_packages_without_a_directory(): array {
		return array(
			'removed-directory' => array( array(), "'acme/app' is not installed at '" ),
			'no-recorded-path'  => array( array( 'install-path' => null ), "Composer recorded no install path for 'acme/app'" ),
		);
	}

	public function test_a_dependency_nothing_installs_replaces_or_provides_fails(): void {
		$this->install( array( self::package( 'acme/app', array( 'require' => array( 'acme/absent' => '*' ) ) ) ), array() );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( "'acme/app' requires 'acme/absent', which is not installed" );

		ScopedPackages::resolve( $this->vendor_dir, array( 'acme/app' ) );
	}

	protected function install( array $packages, array $root_links ): void {
		$this->vendor_dir = ( \realpath( \sys_get_temp_dir() ) ?: \sys_get_temp_dir() ) . '/wp-configs-packages ' . \bin2hex( \random_bytes( 8 ) ) . '/vendor';
		\mkdir( $this->vendor_dir . '/composer', 0777, true );
		foreach ( $packages as $package ) {
			self::assertIsString( $package['name'] );
			\mkdir( $this->vendor_dir . '/' . $package['name'], 0777, true );
		}

		self::record_installed_packages( $this->vendor_dir, array( 'name' => 'acme/project' ) + $root_links, $packages );
	}

	protected static function package( string $name, array $links = array() ): array {
		return $links + array(
			'name'         => $name,
			'version'      => '1.0.0',
			'type'         => 'library',
			'install-path' => '../' . $name,
		);
	}
}
