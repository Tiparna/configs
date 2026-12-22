<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NpmOverridesTest extends TestCase {
	protected const string ROOT = __DIR__ . '/../../';

	public static function provide_packages(): array {
		return array(
			'root'       => array( '' ),
			'block-json' => array( 'node/block-json/' ),
		);
	}

	#[DataProvider( 'provide_packages' )]
	public function test_every_override_lifts_a_package_that_a_dependent_still_holds_below_it( string $dir ): void {
		$manifest = \json_decode( (string) \file_get_contents( self::ROOT . $dir . 'package.json' ), true, flags: \JSON_THROW_ON_ERROR );
		$lock     = \json_decode( (string) \file_get_contents( self::ROOT . $dir . 'package-lock.json' ), true, flags: \JSON_THROW_ON_ERROR );
		self::assertIsArray( $manifest );
		self::assertIsArray( $lock );
		self::assertIsArray( $lock['packages'] ?? null );

		$parser = new VersionParser();
		foreach ( $manifest['overrides'] ?? array() as $name => $range ) {
			$floor   = new Constraint( '>=', $parser->parseConstraints( $range )->getLowerBound()->getVersion() );
			$holding = array();
			foreach ( $lock['packages'] as $path => $package ) {
				$wanted = $package['dependencies'][ $name ] ?? $package['optionalDependencies'][ $name ] ?? null;
				if ( '' !== $path && \is_string( $wanted ) && ! $parser->parseConstraints( $wanted )->matches( $floor ) ) {
					$holding[] = $path;
				}
			}

			self::assertNotSame( array(), $holding, \sprintf( 'Every package that requires %1$s now allows %2$s, so its override in %3$spackage.json can go.', $name, $range, $dir ) );
		}
	}
}
