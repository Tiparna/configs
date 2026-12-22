<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class WorkflowChecksWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public static function provide_extra_workflows(): array {
		return array(
			'none'      => array( '[]', '' ),
			'one-glob'  => array( '["plugins/*/.github/workflows/*.yml"]', '.github/workflows/*.yml,.github/workflows/*.yaml,plugins/*/.github/workflows/*.yml' ),
			'two-globs' => array( '["plugins/*/.github/workflows/*.yml", "tools/ci/*.yaml"]', '.github/workflows/*.yml,.github/workflows/*.yaml,plugins/*/.github/workflows/*.yml,tools/ci/*.yaml' ),
		);
	}

	#[DataProvider( 'provide_extra_workflows' )]
	public function test_actionlint_lints_the_extra_workflows_beside_the_repository_s_own( string $extra_workflows, string $files ): void {
		$result = $this->resolve( $extra_workflows );

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( array( 'files' => $files ), $result['outputs'] );
	}

	public static function provide_malformed_extra_workflows(): array {
		return array(
			'not-json'        => array( 'plugins/*/.github/workflows/*.yml' ),
			'a-string'        => array( '"plugins/*/.github/workflows/*.yml"' ),
			'a-number-entry'  => array( '[1]' ),
			'an-empty-entry'  => array( '[""]' ),
			'a-comma-in-glob' => array( '["plugins/a/x.yml,plugins/b/x.yml"]' ),
		);
	}

	#[DataProvider( 'provide_malformed_extra_workflows' )]
	public function test_a_malformed_list_fails_the_job_and_names_the_input( string $extra_workflows ): void {
		$result = $this->resolve( $extra_workflows );

		self::assertNotSame( 0, $result['status'], $result['output'] );
		self::assertMatchesRegularExpression( '/^::error::extra-workflows /m', $result['output'] );
		self::assertSame( array(), $result['outputs'] );
	}

	public static function provide_probe_answers(): array {
		return array(
			'advanced-security-on'     => array( '200', '[]', 'true', '' ),
			'no-analysis-yet'          => array( '404', '{"message": "no analysis found"}', 'true', '' ),
			'advanced-security-off'    => array( '403', '{"message": "Advanced Security must be enabled for this repository to use code scanning."}', 'false', '::notice::' ),
			'code-security-off'        => array( '403', '{"message": "Code Security must be enabled for this repository to use code scanning."}', 'false', '::notice::' ),
			'another-forbidden-answer' => array( '403', '{"message": "Resource not accessible by integration"}', 'false', '::warning::' ),
			'not-found'                => array( '404', '{"message": "Not Found"}', 'false', '::warning::' ),
			'server-error'             => array( '500', '{}', 'false', '::warning::' ),
		);
	}

	#[DataProvider( 'provide_probe_answers' )]
	public function test_the_sarif_upload_is_skipped_where_advanced_security_is_off_or_unclear( string $code, string $body, string $available, string $annotation ): void {
		$this->stub_curl( $code, $body );
		\mkdir( $this->work_dir . '/runner-temp' );

		$result = $this->run_step(
			'reusable-workflow-checks.yml',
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

	public static function provide_sarif_reports(): array {
		return array(
			'clean'               => array( '{"runs": [{"results": []}]}', 0 ),
			'one-finding'         => array( '{"runs": [{"results": [{"ruleId": "template-injection"}]}]}', 1 ),
			'run-without-results' => array( '{"runs": [{}]}', 1 ),
			'results-not-a-list'  => array( '{"runs": [{"results": {}}]}', 1 ),
			'runs-not-an-array'   => array( '{"runs": {}}', 1 ),
			'two-documents'       => array( '{"runs": []}{"runs": []}', 1 ),
			'empty-file'          => array( '', 1 ),
			'missing-file'        => array( null, 1 ),
		);
	}

	#[DataProvider( 'provide_sarif_reports' )]
	public function test_only_a_readable_report_without_results_passes_the_zizmor_gate( ?string $sarif, int $status ): void {
		$path = $this->work_dir . '/zizmor.sarif';
		if ( null !== $sarif ) {
			\file_put_contents( $path, $sarif );
		}

		$result = $this->run_step( 'reusable-workflow-checks.yml', 'zizmor', 'Fail on zizmor findings', array( 'SARIF' => $path ) );

		self::assertSame( $status, $result['status'], $result['output'] );
		if ( 1 === $status ) {
			self::assertMatchesRegularExpression( '/^::error::/m', $result['output'] );
		}
	}

	protected function resolve( string $extra_workflows ): array {
		return $this->run_step( 'reusable-workflow-checks.yml', 'actionlint', 'Resolve the actionlint files', array( 'EXTRA_WORKFLOWS' => $extra_workflows ) );
	}
}
