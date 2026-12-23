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
		self::assertStringContainsString( '--retry ', $this->curl_calls()[0] ?? '' );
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
		$script = <<<'BASH'
			#!/usr/bin/env bash
			while [ $# -gt 0 ]; do
				case "$1" in
					-d) echo "$2" >> "$HOME/ajv-calls"; shift 2 ;;
					*) shift ;;
				esac
			done
			exit "$AJV_STATUS"
			BASH;
		$this->write_executable( 'bin/ajv', $script );
		$this->stub_curl( '', '{}' );
		return $this->run_step(
			'reusable-block-json-check.yml',
			'validate',
			'Validate block.json files against the WordPress schema',
			array(
				'AJV'        => $this->work_dir . '/bin/ajv',
				'AJV_STATUS' => (string) $ajv_status,
			)
		);
	}
}
