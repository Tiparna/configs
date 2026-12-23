<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class PhpunitWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public static function provide_configs(): array {
		return array(
			'no-config'                        => array( array(), '', array( 'WP_ENV_PHP_VERSION' => '8.5' ) ),
			'unpinned'                         => array( array( '.wp-env.json' => '{ "core": null }' ), '', array( 'WP_ENV_PHP_VERSION' => '8.5' ) ),
			'pinned'                           => array( array( '.wp-env.json' => '{ "phpVersion": "7.4" }' ), '', array() ),
			'pinned-in-the-override'           => array(
				array(
					'.wp-env.json'          => '{}',
					'.wp-env.override.json' => '{ "phpVersion": "7.4" }',
				),
				'',
				array(),
			),
			'pinned-for-one-environment'       => array( array( '.wp-env.json' => '{ "env": { "tests": { "phpVersion": "7.4" } } }' ), '', array() ),
			'pinned-in-the-named-config'       => array(
				array(
					'.wp-env.json'       => '{}',
					'.wp-env.php74.json' => '{ "phpVersion": "7.4" }',
				),
				'.wp-env.php74.json',
				array(),
			),
			'pinned-beside-the-named-override' => array(
				array(
					'.wp-env.php74.json'          => '{}',
					'.wp-env.php74.override.json' => '{ "phpVersion": "7.4" }',
				),
				'.wp-env.php74.json',
				array(),
			),
			'unpinned-in-the-named-config'     => array(
				array(
					'.wp-env.json'       => '{ "phpVersion": "7.4" }',
					'.wp-env.tests.json' => '{}',
				),
				'.wp-env.tests.json',
				array( 'WP_ENV_PHP_VERSION' => '8.5' ),
			),
		);
	}

	#[DataProvider( 'provide_configs' )]
	public function test_the_site_runs_on_php_version_only_where_the_wp_env_config_pins_no_php( array $files, string $config_file, array $exported ): void {
		$this->write_project( $files );

		$result = $this->run_step(
			'reusable-phpunit.yml',
			'phpunit',
			"Resolve the site's PHP",
			array(
				'PHP_VERSION'        => '8.5',
				'WP_ENV_CONFIG_FILE' => $config_file,
			)
		);

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( $exported, $result['env'] );
	}

	public static function provide_site_php_versions(): array {
		return array(
			'set'   => array( '8.6', array( 'WP_ENV_PHP_VERSION' => '8.6' ) ),
			'empty' => array( '', array() ),
		);
	}

	#[DataProvider( 'provide_site_php_versions' )]
	public function test_wp_env_php_version_is_exported_as_the_site_s_php_unless_empty( string $site_php_version, array $exported ): void {
		$result = $this->run_step( 'reusable-phpunit.yml', 'phpunit', "Override the site's PHP", array( 'SITE_PHP_VERSION' => $site_php_version ) );

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( $exported, $result['env'] );
	}

	public function test_the_site_s_php_override_runs_after_the_resolved_php_and_before_the_start(): void {
		$order = array( "Resolve the site's PHP", "Override the site's PHP", 'Start wp-env' );

		self::assertSame( $order, self::step_order( self::job( 'reusable-phpunit.yml', 'phpunit' ), $order ) );
	}

	public function test_the_end_to_end_workflow_resolves_the_site_s_php_with_this_workflow_s_step(): void {
		$phpunit = self::job( 'reusable-phpunit.yml', 'phpunit' );
		$e2e     = self::job( 'reusable-playwright-e2e.yml', 'e2e' );

		$env = $e2e['env'] ?? array();
		self::assertIsArray( $env );
		self::assertArrayNotHasKey( 'WP_ENV_PHP_VERSION', $env );
		self::assertSame( \array_diff_key( self::step( $phpunit, "Resolve the site's PHP" ), array( 'if' => true ) ), self::step( $e2e, "Resolve the site's PHP" ) );
	}

	public static function provide_wp_env_starts(): array {
		return array(
			'plain'                        => array( '', '', 'false', array(), 'start', array() ),
			'xdebug'                       => array( '', 'coverage', 'false', array(), 'start --xdebug=coverage', array() ),
			'multisite-without-override'   => array( '', '', 'true', array(), 'start', array( '.wp-env.override.json' => array( 'multisite' => true ) ) ),
			'multisite-beside-an-override' => array(
				'',
				'',
				'true',
				array( '.wp-env.override.json' => '{"port": 8890}' ),
				'start',
				array(
					'.wp-env.override.json' => array(
						'port'      => 8890,
						'multisite' => true,
					),
				),
			),
			'multisite-for-a-named-config' => array( '.wp-env.tests.json', '', 'true', array(), 'start --config .wp-env.tests.json', array( '.wp-env.tests.override.json' => array( 'multisite' => true ) ) ),
		);
	}

	#[DataProvider( 'provide_wp_env_starts' )]
	public function test_wp_env_starts_with_the_requested_xdebug_mode_and_network( string $config_file, string $xdebug, string $multisite, array $files, string $expected_arguments, array $overrides ): void {
		$this->write_project( $files );
		$this->write_executable( 'project/node_modules/.bin/wp-env', "#!/usr/bin/env bash\necho \"\$*\" > wp-env-arguments\n" );

		$result = $this->run_step(
			'reusable-phpunit.yml',
			'phpunit',
			'Start wp-env',
			array(
				'WP_ENV_CONFIG_FILE' => $config_file,
				'WP_ENV_XDEBUG'      => $xdebug,
				'WP_ENV_MULTISITE'   => $multisite,
			)
		);

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( "$expected_arguments\n", \file_get_contents( $this->work_dir . '/project/wp-env-arguments' ) );
		foreach ( $overrides as $file => $override ) {
			self::assertSame( $override, \json_decode( (string) \file_get_contents( $this->work_dir . "/project/$file" ), true ) );
		}
	}

	public static function provide_node_versions(): array {
		return array(
			'engines'                  => array( '{"engines": {"node": ">=26"}}', 0 ),
			'volta-node'               => array( '{"volta": {"node": "26.0.0"}}', 0 ),
			'volta-extends'            => array( '{"volta": {"extends": "../package.json"}}', 0 ),
			'dev-engines-object'       => array( '{"devEngines": {"runtime": {"name": "node", "version": ">=26"}}}', 0 ),
			'dev-engines-array'        => array( '{"devEngines": {"runtime": [{"name": "bun"}, {"name": "Node", "version": "26"}]}}', 0 ),
			'dev-engines-without-node' => array( '{"devEngines": {"runtime": {"name": "bun", "version": "1"}}}', 1 ),
			'none'                     => array( '{}', 1 ),
		);
	}

	#[DataProvider( 'provide_node_versions' )]
	public function test_package_json_must_declare_a_node_version( string $manifest, int $expected_status ): void {
		$this->write_project( array( 'package.json' => $manifest ) );

		$result = $this->run_step( 'reusable-phpunit.yml', 'phpunit', 'Require a Node version in package.json', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::package\.json declares no Node version/m', $result['output'] );
		}
	}

	public function test_npm_installs_outside_the_workspace_and_comes_first_on_the_path(): void {
		$this->write_project( array( '.npm-tools/node/npm/package-lock.json' => '{}' ) );
		$this->write_executable( 'bin/npm', "#!/usr/bin/env bash\necho \"\$*\" > \"\$HOME/npm-arguments\"\n" );
		\mkdir( $this->work_dir . '/runner-temp' );

		$result = $this->run_step( 'reusable-phpunit.yml', 'phpunit', 'Install npm', array( 'RUNNER_TEMP' => $this->work_dir . '/runner-temp' ) );

		self::assertSame( 0, $result['status'], $result['output'] );
		$tools = $this->work_dir . '/runner-temp/npm-tools/node/npm';
		self::assertSame( "ci --prefix $tools --engine-strict --ignore-scripts --no-audit --no-fund\n", \file_get_contents( $this->work_dir . '/npm-arguments' ) );
		self::assertFileExists( "$tools/package-lock.json" );
		self::assertDirectoryDoesNotExist( $this->work_dir . '/project/.npm-tools' );
		self::assertSame( array( "$tools/node_modules/.bin" ), $result['path'] );
	}

	public static function provide_copied_steps(): array {
		return array(
			'node-version' => array(
				'Require a Node version in package.json',
				array( array( 'reusable-playwright-e2e.yml', 'e2e' ), array( 'reusable-release.yml', 'build' ), array( 'reusable-scripts-styles-lint.yml', 'lint' ) ),
			),
			'npm'          => array(
				'Install npm',
				array( array( 'reusable-playwright-e2e.yml', 'e2e' ), array( 'reusable-release.yml', 'build' ), array( 'reusable-release.yml', 'test' ), array( 'reusable-scripts-styles-lint.yml', 'lint' ) ),
			),
			'wp-env-check' => array(
				'Install npm dependencies',
				array( array( 'reusable-playwright-e2e.yml', 'e2e' ), array( 'reusable-release.yml', 'test' ) ),
			),
			'wp-env-stop'  => array(
				'Stop wp-env',
				array( array( 'reusable-playwright-e2e.yml', 'e2e' ), array( 'reusable-release.yml', 'test' ) ),
			),
		);
	}

	#[DataProvider( 'provide_copied_steps' )]
	public function test_each_copy_of_a_step_runs_this_workflow_s_script( string $name, array $copies ): void {
		$script = self::step( self::job( 'reusable-phpunit.yml', 'phpunit' ), $name )['run'] ?? null;
		self::assertIsString( $script );

		foreach ( $copies as [ $workflow, $job ] ) {
			self::assertSame( $script, self::step( self::job( $workflow, $job ), $name )['run'] ?? null, "$workflow $job" );
		}
	}
}
