<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

trait RunsWorkflowStepsTrait {
	protected string $work_dir;

	#[Before]
	protected function create_work_dir(): void {
		$this->work_dir = ( \realpath( \sys_get_temp_dir() ) ?: \sys_get_temp_dir() ) . '/wp-configs-workflow-' . \bin2hex( \random_bytes( 8 ) );
		\mkdir( $this->work_dir . '/project', 0777, true );
		\mkdir( $this->work_dir . '/bin' );
	}

	#[After]
	protected function remove_work_dir(): void {
		new Filesystem()->remove( $this->work_dir );
	}

	protected function write_project( array $files ): void {
		foreach ( $files as $path => $contents ) {
			$file = $this->work_dir . '/project/' . $path;
			if ( ! \is_dir( \dirname( $file ) ) ) {
				\mkdir( \dirname( $file ), 0777, true );
			}

			\file_put_contents( $file, $contents );
		}
	}

	protected function write_executable( string $path, string $script ): void {
		if ( ! \is_dir( \dirname( $this->work_dir . '/' . $path ) ) ) {
			\mkdir( \dirname( $this->work_dir . '/' . $path ), 0777, true );
		}

		\file_put_contents( $this->work_dir . '/' . $path, $script );
		\chmod( $this->work_dir . '/' . $path, 0755 );
	}

	protected function stub_curl( string $http_code, string $body ): void {
		\file_put_contents( $this->work_dir . '/curl-code', $http_code );
		\file_put_contents( $this->work_dir . '/curl-body', $body );
		$script = <<<'BASH'
			#!/usr/bin/env bash
			echo "$*" >> "$HOME/curl-calls"
			while [ $# -gt 0 ]; do
				case "$1" in
					-o) cp "$HOME/curl-body" "$2"; shift 2 ;;
					*) shift ;;
				esac
			done
			cat "$HOME/curl-code"
			BASH;
		$this->write_executable( 'bin/curl', $script );
	}

	protected function curl_calls(): array {
		return \file( $this->work_dir . '/curl-calls', \FILE_IGNORE_NEW_LINES ) ?: array();
	}

	protected static function job( string $workflow, string $job ): array {
		$definition = Yaml::parseFile( __DIR__ . '/../../.github/workflows/' . $workflow );
		self::assertIsArray( $definition );
		self::assertIsArray( $definition['jobs'] ?? null );
		$job_definition = $definition['jobs'][ $job ] ?? null;
		self::assertIsArray( $job_definition, "No job '$job' in $workflow." );

		return $job_definition;
	}

	protected static function step( array $job, string $name ): array {
		self::assertIsArray( $job['steps'] ?? null );
		foreach ( $job['steps'] as $step ) {
			if ( \is_array( $step ) && ( $step['name'] ?? null ) === $name ) {
				return $step;
			}
		}

		self::fail( "No step named '$name'." );
	}

	protected static function step_order( array $job, array $names ): array {
		self::assertIsArray( $job['steps'] ?? null );
		return \array_values( \array_intersect( \array_column( $job['steps'], 'name' ), $names ) );
	}

	protected function run_step( string $workflow, string $job, string $name, array $env ): array {
		$step   = self::step( self::job( $workflow, $job ), $name );
		$script = $step['run'] ?? null;
		self::assertIsString( $script, "No run step named '$name' in job '$job' of $workflow." );
		self::assertArrayNotHasKey( 'shell', $step );
		self::assertSame( array(), \array_diff_key( (array) ( $step['env'] ?? array() ), $env ), 'The test must set every variable the step declares.' );

		$log = $this->work_dir . '/step.log';
		\file_put_contents( $this->work_dir . '/step.sh', $script );
		foreach ( array( 'github-output', 'github-env', 'github-path' ) as $file ) {
			\file_put_contents( $this->work_dir . '/' . $file, '' );
		}

		\file_put_contents( $log, '' );
		$process = \proc_open(
			array( 'bash', '-e', $this->work_dir . '/step.sh' ), // GitHub Actions runs a step that names no shell this way, so a script fails here exactly as it fails in CI.
			array(
				1 => array( 'file', $log, 'a' ),
				2 => array( 'file', $log, 'a' ),
			),
			$pipes,
			$this->work_dir . '/project',
			$env + array(
				'PATH'          => $this->work_dir . '/bin:' . \getenv( 'PATH' ),
				'HOME'          => $this->work_dir,
				'GITHUB_OUTPUT' => $this->work_dir . '/github-output',
				'GITHUB_ENV'    => $this->work_dir . '/github-env',
				'GITHUB_PATH'   => $this->work_dir . '/github-path',
			)
		);
		self::assertIsResource( $process );
		$status = \proc_close( $process );
		$output = (string) \file_get_contents( $log );

		$files = array(
			'outputs' => 'github-output',
			'env'     => 'github-env',
		);
		$pairs = array();
		foreach ( $files as $key => $file ) {
			$pairs[ $key ] = array();
			$lines         = \file( $this->work_dir . '/' . $file, \FILE_IGNORE_NEW_LINES ) ?: array();
			while ( array() !== $lines ) {
				$line = \array_shift( $lines );

				// GitHub Actions reads name<<delimiter as a value spanning the lines up to the delimiter.
				if ( 1 === \preg_match( '/^([^=]+)<<(.+)$/', $line, $match ) ) {
					$length = \array_search( $match[2], $lines, true );
					self::assertIsInt( $length, "The $key value '$match[1]' has no closing delimiter." );

					$pairs[ $key ][ $match[1] ] = \implode( "\n", \array_splice( $lines, 0, $length ) );
					\array_shift( $lines );
				} elseif ( '' !== $line ) {
					$pair                      = \explode( '=', $line, 2 );
					$pairs[ $key ][ $pair[0] ] = $pair[1] ?? '';
				}
			}
		}

		return array(
			'status'  => $status,
			'output'  => $output,
			'outputs' => $pairs['outputs'],
			'env'     => $pairs['env'],
			'path'    => \file( $this->work_dir . '/github-path', \FILE_IGNORE_NEW_LINES ) ?: array(),
		);
	}
}
