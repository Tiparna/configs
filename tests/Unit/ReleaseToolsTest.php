<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReleaseToolsTest extends TestCase {
	protected const string DIR = __DIR__ . '/../../php/release';

	public function test_the_lock_is_current_with_its_manifest(): void {
		\exec( \sprintf( 'composer validate --strict --working-dir=%s 2>&1', \escapeshellarg( self::DIR ) ), $output, $status );

		self::assertSame( 0, $status, \implode( "\n", $output ) );
	}
}
