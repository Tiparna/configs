<?php declare( strict_types=1 );
/**
 * Example fixture class that the production PHPCS profile passes.
 *
 * @package Acme
 */

namespace Acme\PluginStub;

/**
 * A class that follows the production PHPCS profile.
 */
class Example {
	/**
	 * Says hello.
	 *
	 * @param string $name Name to greet.
	 *
	 * @return string
	 */
	public function say_hello( string $name ): string {
		return "Hello, $name!";
	}
}
