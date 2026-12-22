<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class SupplyChainAuditWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public static function provide_fail_on_findings(): array {
		return array(
			'advisory-mode' => array( 'false' ),
			'failing-mode'  => array( 'true' ),
		);
	}

	#[DataProvider( 'provide_fail_on_findings' )]
	public function test_composer_audit_fails_on_a_filter_list_hit_and_names_the_package( string $fail_on_findings ): void {
		$result = $this->audit( 'malware-filter.json', $fail_on_findings );

		self::assertNotSame( 0, $result['status'], $result['output'] );
		self::assertMatchesRegularExpression( '/^::error::.*acme\/compromised/m', $result['output'] );
	}

	#[DataProvider( 'provide_fail_on_findings' )]
	public function test_composer_audit_reports_an_unreadable_report( string $fail_on_findings ): void {
		$result = $this->audit( null, $fail_on_findings );

		self::assertNotSame( 0, $result['status'], $result['output'] );
		self::assertMatchesRegularExpression( '/^::error::composer audit failed before producing a valid findings report\.$/m', $result['output'] );
	}

	public static function provide_composer_reports(): array {
		return array(
			'advisory-in-advisory-mode' => array( 'advisory.json', 'false', 0 ),
			'advisory-in-failing-mode'  => array( 'advisory.json', 'true', 1 ),
			'cooldown-in-advisory-mode' => array( 'cooldown.json', 'false', 0 ),
			'cooldown-in-failing-mode'  => array( 'cooldown.json', 'true', 1 ),
		);
	}

	#[DataProvider( 'provide_composer_reports' )]
	public function test_composer_audit_fails_on_findings_only_in_failing_mode( string $fixture, string $fail_on_findings, int $expected_status ): void {
		$result = $this->audit( $fixture, $fail_on_findings );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 0 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::warning::/m', $result['output'] );
		} else {
			self::assertDoesNotMatchRegularExpression( '/^::error::/m', $result['output'] );
		}
	}

	public static function provide_npm_reports(): array {
		$findings = '{"metadata": {"vulnerabilities": {"info": 0, "low": 1, "moderate": 0, "high": 0, "critical": 0, "total": 1}}}';

		return array(
			'clean-audit'                   => array( '{"metadata": {"vulnerabilities": {"total": 0}}}', 0, 'false', 0, '' ),
			'findings-in-advisory-mode'     => array( $findings, 1, 'false', 0, '::warning::npm audit reported findings' ),
			'findings-in-failing-mode'      => array( $findings, 1, 'true', 1, '' ),
			'error-report-in-advisory-mode' => array( '{"error": {"code": "ENOLOCK"}}', 1, 'false', 1, '::error::npm audit failed before producing a valid findings report.' ),
			'unreadable-report'             => array( 'not json', 1, 'false', 1, '::error::npm audit failed before producing a valid findings report.' ),
			'no-findings-but-a-failure'     => array( '{"metadata": {"vulnerabilities": {"total": 0}}}', 1, 'false', 1, '::error::npm audit failed before producing a valid findings report.' ),
		);
	}

	#[DataProvider( 'provide_npm_reports' )]
	public function test_npm_audit_softens_only_a_report_that_holds_findings( string $report, int $npm_status, string $fail_on_findings, int $expected_status, string $annotation ): void {
		$this->write_executable( 'bin/npm', "#!/usr/bin/env bash\nprintf '%s\\n' " . \escapeshellarg( $report ) . "\nexit $npm_status\n" );

		$result = $this->run_step(
			'reusable-supply-chain-audit.yml',
			'npm-audit',
			'Run npm audit',
			array(
				'AUDIT_FLAGS'      => '--omit=dev --audit-level=high',
				'FAIL_ON_FINDINGS' => $fail_on_findings,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( '' !== $annotation ) {
			self::assertStringContainsString( $annotation, $result['output'] );
		}
	}

	protected function audit( ?string $fixture, string $fail_on_findings ): array {
		$report = \is_null( $fixture ) ? '/dev/null' : __DIR__ . '/../Fixtures/composer-audit/' . $fixture;
		$this->write_executable( 'bin/composer', "#!/usr/bin/env bash\ncat " . \escapeshellarg( $report ) . "\nexit 1\n" );

		return $this->run_step(
			'reusable-supply-chain-audit.yml',
			'composer-audit',
			'Run composer audit',
			array(
				'AUDIT_FLAGS'      => '--abandoned=report',
				'FAIL_ON_FINDINGS' => $fail_on_findings,
			)
		);
	}
}
