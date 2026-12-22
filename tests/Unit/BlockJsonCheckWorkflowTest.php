<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class BlockJsonCheckWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public function test_each_block_json_is_validated_with_the_locked_ajv(): void {
		$this->write_project(
			array(
				'blocks/greeting/block.json'   => '{}',
				'blocks/notice/block.json'     => '{}',
				'node_modules/acme/block.json' => '{}',
				'vendor/acme/block.json'       => '{}',
				'.block-json-tools/node/block-json/block.json' => '{}',
			)
		);

		$result = $this->validate();

		self::assertSame( 0, $result['status'], $result['output'] );
		$validated = \file( $this->work_dir . '/ajv-calls', \FILE_IGNORE_NEW_LINES ) ?: array();
		\sort( $validated );
		self::assertSame( array( './blocks/greeting/block.json', './blocks/notice/block.json' ), $validated );
		self::assertFileDoesNotExist( $this->work_dir . '/npx-calls' );
		self::assertStringContainsString( '--retry ', (string) \file_get_contents( $this->work_dir . '/curl-calls' ) );
	}

	public function test_every_invalid_block_json_is_reported(): void {
		$this->write_project(
			array(
				'blocks/greeting/block.json' => '{}',
				'blocks/notice/block.json'   => '{}',
			)
		);

		$result = $this->validate( 1 );

		self::assertNotSame( 0, $result['status'], $result['output'] );
		$validated = \file( $this->work_dir . '/ajv-calls', \FILE_IGNORE_NEW_LINES ) ?: array();
		\sort( $validated );
		self::assertSame( array( './blocks/greeting/block.json', './blocks/notice/block.json' ), $validated );
	}

	public function test_a_project_without_blocks_validates_nothing(): void {
		$result = $this->validate();

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertStringContainsString( 'nothing to validate', $result['output'] );
		self::assertFileDoesNotExist( $this->work_dir . '/ajv-calls' );
	}

	protected function validate( int $ajv_status = 0 ): array {
		$this->write_executable( 'bin/ajv', "#!/usr/bin/env bash\nwhile [ \$# -gt 0 ]; do\n\tcase \"\$1\" in\n\t\t-d) echo \"\$2\" >> \"\$HOME/ajv-calls\"; shift 2 ;;\n\t\t*) shift ;;\n\tesac\ndone\nexit $ajv_status\n" );
		$this->write_executable( 'bin/npx', "#!/usr/bin/env bash\necho \"npx \$*\" >> \"\$HOME/npx-calls\"\nexit 1\n" );
		$this->write_executable( 'bin/curl', "#!/usr/bin/env bash\necho \"\$*\" >> \"\$HOME/curl-calls\"\nwhile [ \$# -gt 0 ]; do\n\tcase \"\$1\" in\n\t\t-o) echo '{}' > \"\$2\"; shift 2 ;;\n\t\t*) shift ;;\n\tesac\ndone\n" );

		return $this->run_step(
			'reusable-block-json-check.yml',
			'validate',
			'Validate block.json files against the WordPress schema',
			array( 'AJV' => $this->work_dir . '/bin/ajv' )
		);
	}
}
