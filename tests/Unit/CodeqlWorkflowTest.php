<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class CodeqlWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public static function provide_probe_answers(): array {
		return array(
			'advanced-security-on'     => array( '200', '[]', 'true', '' ),
			'no-analysis-yet'          => array( '404', '{"message": "no analysis found"}', 'true', '' ),
			'advanced-security-off'    => array( '403', '{"message": "Advanced Security must be enabled for this repository to use code scanning."}', 'false', '::notice::' ),
			'code-security-off'        => array( '403', '{"message": "Code Security must be enabled for this repository to use code scanning."}', 'false', '::notice::' ),
			'another-forbidden-answer' => array( '403', '{"message": "Resource not accessible by integration"}', 'true', '::warning::' ),
			'not-found'                => array( '404', '{"message": "Not Found"}', 'true', '::warning::' ),
			'server-error'             => array( '500', '{}', 'true', '::warning::' ),
		);
	}

	#[DataProvider( 'provide_probe_answers' )]
	public function test_analyze_is_skipped_only_where_advanced_security_is_off( string $code, string $body, string $available, string $annotation ): void {
		$this->stub_curl( $code, $body );
		\mkdir( $this->work_dir . '/runner-temp' );

		$result = $this->run_step(
			'reusable-codeql.yml',
			'detect-ghas',
			'Detect GitHub Advanced Security availability',
			array(
				'GH_TOKEN'       => 'token',
				'REPO'           => 'acme/acme-plugin',
				'RUNNER_TEMP'    => $this->work_dir . '/runner-temp',
				'GITHUB_API_URL' => 'https://api.example.test',
			)
		);

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( array( 'ghas-available' => $available ), $result['outputs'] );
		if ( '' === $annotation ) {
			self::assertStringNotContainsString( '::', $result['output'] );
		} else {
			self::assertStringContainsString( $annotation, $result['output'] );
		}

		$calls = $this->curl_calls();
		self::assertCount( 1, $calls );
		self::assertStringContainsString( '--retry ', $calls[0] );
		self::assertStringContainsString( 'https://api.example.test/repos/acme/acme-plugin/code-scanning/alerts?per_page=1', $calls[0] );
	}
}
