<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Config\Tests\Support\RunsWorkflowStepsTrait;

final class ReleaseWorkflowTest extends TestCase {
	use RunsWorkflowStepsTrait;

	public static function provide_main_plugin_files(): array {
		$header = self::plugin_header( array() );
		return array(
			'named-after-the-slug'      => array(
				array(
					'acme-plugin.php' => $header,
					'uninstall.php'   => "<?php\n",
				),
				'acme-plugin.php',
				'',
			),
			'named-apart-from-the-slug' => array( array( 'main.php' => $header ), 'main.php', '' ),
			'no-header'                 => array( array( 'uninstall.php' => "<?php\n" ), null, 'none' ),
			'two-headers'               => array(
				array(
					'main.php'  => $header,
					'other.php' => $header,
				),
				null,
				'main.php other.php',
			),
			'header-in-a-subfolder'     => array( array( 'src/main.php' => $header ), null, 'none' ),
			'header-past-8-kb'          => array( array( 'main.php' => "<?php\n" . \str_repeat( "//\n", 3000 ) . "/**\n * Plugin Name: Acme Plugin\n */\n" ), null, 'none' ),
		);
	}

	#[DataProvider( 'provide_main_plugin_files' )]
	public function test_the_main_plugin_file_is_the_one_root_php_file_with_a_plugin_header( array $files, ?string $expected, string $named ): void {
		$this->write_project( $files );

		$result = $this->run_build_step( 'Find the main plugin file', array() );

		if ( \is_null( $expected ) ) {
			self::assertSame( 1, $result['status'], $result['output'] );
			self::assertMatchesRegularExpression( '/^::error::.*' . \preg_quote( $named, '/' ) . '/m', $result['output'] );
			self::assertSame( array(), $result['env'] );

			return;
		}

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( array( 'ENTRY_FILE' => $expected ), $result['env'] );
	}

	public static function provide_versions(): array {
		return array(
			'tag-header-and-readme-agree'          => array( '1.2.3', '1.2.3', 'true', '1.2.3', 0 ),
			'github-build-without-readme'          => array( '1.2.3', '1.2.3', 'false', null, 0 ),
			'dry-run-without-tag'                  => array( '', '1.2.3', 'false', null, 0 ),
			'tag-differs-from-header'              => array( '1.2.4', '1.2.3', 'false', null, 1 ),
			'readme-differs-from-header'           => array( '1.2.3', '1.2.3', 'false', '1.2.2', 1 ),
			'wp-org-build-without-readme'          => array( '1.2.3', '1.2.3', 'true', null, 1 ),
			'prerelease-keeps-the-last-stable-tag' => array( '1.3.0-beta.1', '1.3.0-beta.1', 'true', '1.2.3', 0 ),
			'prerelease-tag-differs-from-header'   => array( '1.3.0-beta.2', '1.3.0-beta.1', 'true', '1.2.3', 1 ),
		);
	}

	#[DataProvider( 'provide_versions' )]
	public function test_versions_must_agree( string $tag_version, string $header_version, string $wp_org, ?string $stable_tag, int $expected_status ): void {
		$files = array( 'main.php' => self::plugin_header( array( 'Version' => $header_version ) ) );
		if ( ! \is_null( $stable_tag ) ) {
			$files['readme.txt'] = "=== Acme Plugin ===\nStable tag: $stable_tag\n";
		}

		$this->write_project( $files );

		$result = $this->run_build_step(
			'Verify version consistency',
			array(
				'TAG_VERSION' => $tag_version,
				'WP_ORG'      => $wp_org,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 0 === $expected_status ) {
			self::assertSame( $header_version, $result['outputs']['version'] ?? null );
		}
	}

	public static function provide_text_domains(): array {
		return array(
			'header-and-composer-match-the-slug' => array( 'acme-plugin', 'acme-plugin', 0 ),
			'no-composer-text-domain'            => array( 'acme-plugin', null, 0 ),
			'header-differs-from-the-slug'       => array( 'acme', null, 1 ),
			'composer-differs-from-the-slug'     => array( 'acme-plugin', 'acme', 1 ),
		);
	}

	#[DataProvider( 'provide_text_domains' )]
	public function test_text_domain_must_equal_the_slug( string $header, ?string $composer, int $expected_status ): void {
		$extra = \is_null( $composer ) ? array() : array( 'text-domain' => $composer );
		$this->write_project(
			array(
				'main.php'      => self::plugin_header( array( 'Text Domain' => $header ) ),
				'composer.json' => (string) \json_encode( array( 'extra' => (object) $extra ) ),
			)
		);

		$result = $this->run_build_step( 'Verify the text domain', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
	}

	public static function provide_pot_files(): array {
		return array(
			'pot-references-the-scoped-strings' => array( "#: vendor-prefixed/acme/library/src/strings.php:3\nmsgid \"Hello\"\nmsgstr \"\"\n", 0 ),
			'pot-misses-the-scoped-strings'     => array( "#: main.php:12\nmsgid \"Hello\"\nmsgstr \"\"\n", 1 ),
		);
	}

	#[DataProvider( 'provide_pot_files' )]
	public function test_pot_must_cover_the_scoped_strings( string $pot, int $expected_status ): void {
		$this->write_project(
			array(
				'vendor-prefixed/acme/library/src/strings.php' => "<?php\n\n__( 'Hello', 'acme-plugin' );\n",
				'languages/acme-plugin.pot' => $pot,
			)
		);

		$result = $this->run_build_step( 'Verify the POT covers the scoped strings', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
	}

	public static function provide_header_floors(): array {
		$framework   = array(
			'require' => array( 'php' => '>=8.5' ),
			'extra'   => array(
				'requires-wp'      => '7.1',
				'requires-plugins' => array( 'woocommerce' ),
			),
		);
		$woocommerce = array(
			'extra' => array(
				'requires-wc'      => '11.2',
				'requires-plugins' => array( 'woocommerce' ),
			),
		);

		return array(
			'woocommerce-header-covers-a-package'       => array(
				array(
					'Requires PHP'         => '8.5',
					'Requires Plugins'     => 'woocommerce',
					'WC requires at least' => '11.2',
				),
				array( 'acme/commerce' => $woocommerce ),
				0,
				'',
			),
			'woocommerce-header-below-a-package'        => array(
				array(
					'Requires PHP'         => '8.5',
					'Requires Plugins'     => 'woocommerce',
					'WC requires at least' => '11.1',
				),
				array( 'acme/commerce' => $woocommerce ),
				1,
				'acme/commerce',
			),
			'woocommerce-header-missing'                => array(
				array(
					'Requires PHP'     => '8.5',
					'Requires Plugins' => 'woocommerce',
				),
				array( 'acme/commerce' => $woocommerce ),
				1,
				'acme/commerce',
			),
			'headers-cover-every-package'               => array(
				array(
					'Requires PHP'      => '8.5',
					'Requires at least' => '7.1',
					'Requires Plugins'  => 'akismet, woocommerce',
				),
				array( 'acme/framework' => $framework ),
				0,
				'',
			),
			'bootstrap-only-plugin-keeps-its-own-floor' => array(
				array(
					'Requires PHP'      => '7.4',
					'Requires at least' => '6.8',
				),
				array( 'acme/bootstrap' => array( 'require' => array( 'php' => '^7.4 || ^8.0' ) ) ),
				0,
				'',
			),
			'php-header-below-a-scoped-package'         => array(
				array(
					'Requires PHP'      => '8.4',
					'Requires at least' => '7.1',
					'Requires Plugins'  => 'woocommerce',
				),
				array( 'acme/framework' => $framework ),
				1,
				'acme/framework',
			),
			'wordpress-header-below-a-package'          => array(
				array(
					'Requires PHP'      => '8.5',
					'Requires at least' => '7.0',
					'Requires Plugins'  => 'woocommerce',
				),
				array( 'acme/framework' => $framework ),
				1,
				'acme/framework',
			),
			'required-plugin-missing-from-header'       => array(
				array(
					'Requires PHP'      => '8.5',
					'Requires at least' => '7.1',
				),
				array( 'acme/framework' => $framework ),
				1,
				'woocommerce',
			),
			'constraint-forms-composer-reads'           => array(
				array( 'Requires PHP' => '7.4' ),
				array(
					'acme/range'     => array( 'require' => array( 'php' => '7.4 - 8.3' ) ),
					'acme/preview'   => array( 'require' => array( 'php' => '>=7.2.0-dev' ) ),
					'acme/candidate' => array( 'require' => array( 'php' => '>=7.3.0RC1' ) ),
				),
				0,
				'',
			),
			'constraint-composer-cannot-read'           => array(
				array( 'Requires PHP' => '8.5' ),
				array( 'acme/broken' => array( 'require' => array( 'php' => 'eight' ) ) ),
				1,
				"Cannot read the PHP constraint 'eight' of acme/broken.",
			),
			'php-header-below-a-vendor-package'         => array(
				array( 'Requires PHP' => '7.1' ),
				array(),
				1,
				'acme/runtime',
			),
		);
	}

	#[DataProvider( 'provide_header_floors' )]
	public function test_headers_must_cover_the_shipped_packages( array $headers, array $scoped, int $expected_status, string $named ): void {
		$files = array(
			'main.php'                       => self::plugin_header( $headers ),
			'composer.json'                  => '{}',
			'vendor/composer/installed.json' => (string) \json_encode(
				array(
					'packages'          => array(
						array(
							'name'    => 'acme/runtime',
							'require' => array( 'php' => '>=7.2' ),
						),
						array(
							'name'    => 'phpunit/phpunit',
							'require' => array( 'php' => '>=8.6' ),
						),
					),
					'dev'               => true,
					'dev-package-names' => array( 'phpunit/phpunit' ),
				)
			),
		);
		foreach ( $scoped as $name => $manifest ) {
			$files[ "vendor-prefixed/$name/composer.json" ] = (string) \json_encode( array( 'name' => $name ) + $manifest );
		}

		$this->write_project( $files );

		$this->write_release_tools();

		$result = $this->run_build_step( 'Verify the headers cover the shipped packages', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( '' !== $named ) {
			self::assertMatchesRegularExpression( '/^::error::.*' . \preg_quote( $named, '/' ) . '/m', $result['output'] );
		}
	}

	public static function provide_vendor_directories(): array {
		return array(
			'default-vendor-directory' => array( '{}', 'vendor' ),
			'custom-vendor-directory'  => array( '{"config": {"vendor-dir": "lib/deps"}}', 'lib/deps' ),
		);
	}

	#[DataProvider( 'provide_vendor_directories' )]
	public function test_headers_must_cover_the_packages_in_composer_s_vendor_directory( string $manifest, string $vendor_dir ): void {
		$this->write_project(
			array(
				'main.php'                            => self::plugin_header( array( 'Requires PHP' => '8.5' ) ),
				'composer.json'                       => $manifest,
				"$vendor_dir/composer/installed.json" => (string) \json_encode(
					array(
						'packages' => array(
							array(
								'name'    => 'acme/runtime',
								'require' => array( 'php' => '>=8.6' ),
							),
						),
					)
				),
			)
		);

		$this->write_release_tools();

		$result = $this->run_build_step( 'Verify the headers cover the shipped packages', array() );

		self::assertSame( 1, $result['status'], $result['output'] );
		self::assertMatchesRegularExpression( '/^::error::.*acme\/runtime/m', $result['output'] );
	}

	public static function provide_project_floors(): array {
		return array(
			'header-meets-the-project-floor' => array( '8.5', 0 ),
			'header-below-the-project-floor' => array( '7.4', 1 ),
		);
	}

	#[DataProvider( 'provide_project_floors' )]
	public function test_headers_must_cover_the_project_s_own_floor( string $requires_php, int $expected_status ): void {
		$this->write_project(
			array(
				'main.php'      => self::plugin_header( array( 'Requires PHP' => $requires_php ) ),
				'composer.json' => (string) \json_encode(
					array(
						'name'    => 'acme/plugin',
						'require' => array( 'php' => '>=8.5' ),
					)
				),
			)
		);

		$this->write_release_tools();

		$result = $this->run_build_step( 'Verify the headers cover the shipped packages', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::.*acme\/plugin/m', $result['output'] );
		}
	}

	public static function provide_archive_entries(): array {
		return array(
			'plugin-files-only'          => array( 'src/Plugin.php', 0 ),
			'changelog-file'             => array( 'CHANGELOG.md', 0 ),
			'tests-ruleset'              => array( 'phpcs.tests.dist.xml', 1 ),
			'hidden-tests-ruleset'       => array( '.phpcs.tests.xml', 1 ),
			'dist-suffixed-ruleset'      => array( 'phpcs.xml.dist', 1 ),
			'profile-phpstan-config'     => array( 'phpstan.bootstrap.neon', 1 ),
			'hidden-dist-phpstan-config' => array( '.phpstan.neon.dist', 1 ),
			'dist-named-phpunit'         => array( 'phpunit.dist.xml', 1 ),
			'phpunit-result-cache'       => array( '.phpunit.result.cache', 1 ),
			'phpunit-cache-directory'    => array( '.phpunit.cache/test-results', 1 ),
			'agent-instructions'         => array( 'AGENTS.md', 1 ),
			'agent-instructions-link'    => array( 'CLAUDE.md', 1 ),
			'contributing-guide'         => array( 'CONTRIBUTING.md', 1 ),
			'security-policy'            => array( 'SECURITY.md', 1 ),
			'postcss-config'             => array( 'postcss.config.js', 1 ),
			'mutation-config'            => array( 'infection.integration.json', 1 ),
			'changelog-fragment'         => array( 'changelog/fix-the-thing', 1 ),
			'node-modules'               => array( 'node_modules/x', 1 ),
			'secret-env-file'            => array( '.env', 1 ),
			'nested-auth-json'           => array( 'nested/auth.json', 1 ),
			'bundled-certificate'        => array( 'vendor/acme/ca.pem', 0 ),
			'bundled-scoped-certificate' => array( 'vendor-prefixed/acme/ca.pem', 0 ),
			'private-key-under-vendor'   => array( 'vendor/acme/private.key', 1 ),
			'private-key-under-scoped'   => array( 'vendor-prefixed/acme/private.key', 1 ),
		);
	}

	#[DataProvider( 'provide_archive_entries' )]
	public function test_archive_must_not_ship_development_files( string $entry, int $expected_status ): void {
		$this->write_archive( array( 'acme-plugin.php', $entry ) );

		$result = $this->run_build_step( 'Assert the archive holds no forbidden entries', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
	}

	public static function provide_scoped_archives(): array {
		$autoloader = 'vendor-prefixed/scoper-autoload.php';
		$client     = 'vendor-prefixed/acme/library/src/Client.php';
		$server     = 'vendor-prefixed/acme/library/src/Server.php';

		return array(
			'every-scoped-file-shipped' => array( array( 'acme-plugin.php', $autoloader, $client, $server ), true, 0, '' ),
			'autoloader-missing'        => array( array( 'acme-plugin.php', $client, $server ), true, 1, 'scoper-autoload.php' ),
			'scoped-file-missing'       => array( array( 'acme-plugin.php', $autoloader, $client ), true, 1, $server ),
			'scoped-package-missing'    => array( array( 'acme-plugin.php', $autoloader ), true, 1, $client ),
			'scoping-never-ran'         => array( array( 'acme-plugin.php', $autoloader, $client, $server ), false, 1, 'did not run' ),
		);
	}

	#[DataProvider( 'provide_scoped_archives' )]
	public function test_the_archive_must_ship_every_scoped_php_file( array $archived, bool $scoped, int $expected_status, string $named ): void {
		$this->write_archive( $archived );
		if ( $scoped ) {
			// A distribution may leave a scoped package's metadata out, but never its PHP.
			$this->write_project(
				array(
					'vendor-prefixed/scoper-autoload.php' => "<?php\n",
					'vendor-prefixed/acme/library/composer.json' => '{"name": "acme/library"}',
					'vendor-prefixed/acme/library/README.md' => "# acme/library\n",
					'vendor-prefixed/acme/library/src/Client.php' => "<?php\n",
					'vendor-prefixed/acme/library/src/Server.php' => "<?php\n",
				)
			);
		}

		$result = $this->run_build_step( 'Assert the archive bundles the scoped packages', array() );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( '' !== $named ) {
			self::assertMatchesRegularExpression( '/^::error::.*' . \preg_quote( $named, '/' ) . '/m', $result['output'] );
		}
	}

	public static function provide_provenance_runs(): array {
		$required = '[".github/workflows/tests.yml", ".github/workflows/quality.yml"]';
		$tests    = self::workflow_run( '.github/workflows/tests.yml' );

		return array(
			'every-required-workflow-passed' => array( $required, array( $tests, self::workflow_run( '.github/workflows/quality.yml' ) ), 0, '' ),
			'one-required-workflow-missing'  => array( $required, array( $tests ), 1, '.github/workflows/quality.yml' ),
			'pull-request-run'               => array( $required, array( $tests, self::workflow_run( '.github/workflows/quality.yml', array( 'event' => 'pull_request' ) ) ), 1, '.github/workflows/quality.yml' ),
			'failed-run'                     => array( $required, array( $tests, self::workflow_run( '.github/workflows/quality.yml', array( 'conclusion' => 'failure' ) ) ), 1, '.github/workflows/quality.yml' ),
			'run-of-another-commit'          => array( $required, array( $tests, self::workflow_run( '.github/workflows/quality.yml', array( 'head_sha' => 'def456' ) ) ), 1, '.github/workflows/quality.yml' ),
			'required-workflows-not-a-list'  => array( '".github/workflows/tests.yml"', array(), 1, 'non-empty JSON array' ),
			'actions-api-unavailable'        => array( $required, null, 1, 'Unable to list' ),
		);
	}

	#[DataProvider( 'provide_provenance_runs' )]
	public function test_a_release_needs_a_successful_push_run_of_every_required_workflow( string $required, ?array $runs, int $expected_status, string $named ): void {
		// Like the runs API, the stub answers only the runs of the head_sha it is asked for, and it filters them through the step's own --jq.
		$script = <<<'BASH'
			#!/usr/bin/env bash
			printf '%s\n' "$@" > "$HOME/gh-arguments"
			if [ ! -f "$HOME/runs.json" ]; then exit 1; fi
			while [ $# -gt 0 ]; do
				case "$1" in
					--raw-field)
						case "$2" in head_sha=*) sha="${2#head_sha=}" ;; esac
						shift 2
						;;
					--jq) filter="$2"; shift 2 ;;
					*) shift ;;
				esac
			done
			jq --arg sha "$sha" '.workflow_runs |= map( select( .head_sha == $sha ) )' "$HOME/runs.json" | jq -r "$filter"
			BASH;
		$this->write_executable( 'bin/gh', $script );
		if ( ! \is_null( $runs ) ) {
			\file_put_contents( $this->work_dir . '/runs.json', (string) \json_encode( array( 'workflow_runs' => $runs ) ) );
		}

		$result = $this->run_step(
			'reusable-release.yml',
			'provenance',
			'Verify the required workflows passed',
			array(
				'GH_TOKEN'           => 'token',
				'REPOSITORY'         => 'acme/acme-plugin',
				'SHA'                => 'abc123',
				'REQUIRED_WORKFLOWS' => $required,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( '' !== $named ) {
			self::assertMatchesRegularExpression( '/^::error::.*' . \preg_quote( $named, '/' ) . '/m', $result['output'] );
		}

		if ( \is_file( $this->work_dir . '/gh-arguments' ) ) {
			$arguments = \file( $this->work_dir . '/gh-arguments', \FILE_IGNORE_NEW_LINES ) ?: array();
			self::assertContains( 'repos/acme/acme-plugin/actions/runs', $arguments );
			self::assertContains( 'head_sha=abc123', $arguments );
			self::assertContains( 'status=success', $arguments );
		}
	}

	public static function provide_release_inputs(): array {
		return array(
			'version-tag'                           => array( 'tag', 'v1.2.3', '.', 'true', 'acme-plugin', 0, '1.2.3' ),
			'tag-with-a-leading-zero'               => array( 'tag', 'v1.02.3', '.', 'true', 'acme-plugin', 1, 'no leading zeros' ),
			'prerelease-tag'                        => array( 'tag', 'v1.3.0-beta.1', '.', 'true', 'acme-plugin', 0, '1.3.0-beta.1' ),
			'prerelease-tag-without-a-number'       => array( 'tag', 'v1.3.0-rc', '.', 'true', 'acme-plugin', 0, '1.3.0-rc' ),
			'prerelease-label-outside-the-set'      => array( 'tag', 'v1.3.0-pre.1', '.', 'true', 'acme-plugin', 1, 'Releases run from version tags only' ),
			'uppercase-prerelease-label'            => array( 'tag', 'v1.3.0-RC.1', '.', 'true', 'acme-plugin', 1, 'Releases run from version tags only' ),
			'prerelease-number-with-a-leading-zero' => array( 'tag', 'v1.3.0-beta.01', '.', 'true', 'acme-plugin', 1, 'no leading zeros' ),
			'branch-with-publish'                   => array( 'branch', 'trunk', '.', 'true', 'acme-plugin', 1, 'is not a tag' ),
			'branch-without-publish'                => array( 'branch', 'trunk', 'plugins/acme-plugin', 'false', 'acme-plugin', 0, '' ),
			'dot-dot-path-segment'                  => array( 'tag', 'v1.2.3', 'plugins/../acme-plugin', 'true', 'acme-plugin', 1, 'project-path must be a relative path' ),
			'absolute-path'                         => array( 'tag', 'v1.2.3', '/tmp/acme-plugin', 'true', 'acme-plugin', 1, 'project-path must be a relative path' ),
			'path-out-of-pattern'                   => array( 'tag', 'v1.2.3', 'plugins/acme plugin', 'true', 'acme-plugin', 1, 'project-path must be a relative path' ),
			'slug-out-of-pattern'                   => array( 'tag', 'v1.2.3', '.', 'true', 'Acme_Plugin', 1, 'plugin-slug must match' ),
		);
	}

	#[DataProvider( 'provide_release_inputs' )]
	public function test_a_release_runs_from_a_version_tag_with_a_safe_slug_and_path( string $ref_type, string $ref_name, string $project_path, string $publish, string $slug, int $expected_status, string $expected ): void {
		$result = $this->run_build_step(
			'Enforce the release inputs',
			array(
				'REF_TYPE'     => $ref_type,
				'REF_NAME'     => $ref_name,
				'PROJECT_PATH' => $project_path,
				'PUBLISH'      => $publish,
				'PLUGIN_SLUG'  => $slug,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::.*' . \preg_quote( $expected, '/' ) . '/m', $result['output'] );
		} else {
			self::assertSame( array( 'tag-version' => $expected ), $result['outputs'] );
		}
	}

	public static function provide_changelogs(): array {
		return array(
			'dated-section'              => array( "# Changelog\n\n## 1.2.0 - 2026-10-29\n\n- Fixed a thing.\n\n## 1.1.0 - 2026-10-01\n\n- An older thing.\n", '1.2.0', 0, "\n- Fixed a thing.\n" ),
			'bracketed-section'          => array( "## [1.2.0] - 2026-10-29\n\n- Fixed a thing.\n", '1.2.0', 0, "\n- Fixed a thing." ),
			'prerelease-section'         => array( "## 1.3.0-beta.1 - 2026-11-06\n\n- A beta thing.\n\n## 1.2.0 - 2026-10-29\n\n- Fixed a thing.\n", '1.3.0-beta.1', 0, "\n- A beta thing.\n" ),
			'dots-are-not-wildcards'     => array( "## 1a2a0 - 2026-10-29\n\n- Not this version.\n", '1.2.0', 1, '' ),
			'no-section-for-the-version' => array( "## 1.1.0 - 2026-10-01\n\n- An older thing.\n", '1.2.0', 1, '' ),
			'blank-section'              => array( "## 1.2.0 - 2026-10-29\n\n \n\t\n## 1.1.0 - 2026-10-01\n\n- An older thing.\n", '1.2.0', 1, '' ),
			'no-changelog'               => array( null, '1.2.0', 0, '' ),
		);
	}

	#[DataProvider( 'provide_changelogs' )]
	public function test_the_build_takes_the_release_notes_from_the_version_s_changelog_section( ?string $changelog, string $version, int $expected_status, string $notes ): void {
		if ( ! \is_null( $changelog ) ) {
			$this->write_project( array( 'CHANGELOG.md' => $changelog ) );
		}

		$result = $this->run_build_step(
			'Verify the changelog section',
			array(
				'VERSION' => $version,
				'PUBLISH' => 'false',
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::.*no section for ' . \preg_quote( $version, '/' ) . '/m', $result['output'] );
			return;
		}

		self::assertSame( $notes, $result['outputs']['release-notes'] ?? '' );
	}

	public static function provide_unreleased_sections(): array {
		return array(
			'unreleased-section-on-a-release'            => array( "## 2.0.0 - unreleased\n\n- Rebuilt.\n", 'true', 1 ),
			'bracketed-unreleased-section-on-a-release'  => array( "## [2.0.0] - Unreleased\n\n- Rebuilt.\n", 'true', 1 ),
			'unreleased-section-on-a-rehearsal'          => array( "## 2.0.0 - unreleased\n\n- Rebuilt.\n", 'false', 0 ),
			'dated-section-on-a-release'                 => array( "## 2.0.0 - 2026-11-27\n\n- Rebuilt.\n", 'true', 0 ),
			'unreleased-section-of-another-version'      => array( "## 2.1.0 - unreleased\n\n- Later.\n\n## 2.0.0 - 2026-11-27\n\n- Rebuilt.\n", 'true', 0 ),
			'unreleased-in-the-notes-of-a-dated-section' => array( "## 2.0.0 - 2026-11-27\n\n- Dropped the unreleased beta's option.\n", 'true', 0 ),
		);
	}

	#[DataProvider( 'provide_unreleased_sections' )]
	public function test_a_publishing_run_refuses_a_changelog_section_still_unreleased( string $changelog, string $publish, int $expected_status ): void {
		$this->write_project( array( 'CHANGELOG.md' => $changelog ) );

		$result = $this->run_build_step(
			'Verify the changelog section',
			array(
				'VERSION' => '2.0.0',
				'PUBLISH' => $publish,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::.*2\.0\.0.*unreleased.*changelogger write --amend/m', $result['output'] );
			return;
		}

		self::assertArrayHasKey( 'release-notes', $result['outputs'] );
	}

	public static function provide_release_notes(): array {
		return array(
			'changelog-notes' => array( '1.2.0', "\n- Fixed a thing.", array( '--notes-file', '{notes}' ) ),
			'generated-notes' => array( '1.2.0', '', array( '--generate-notes' ) ),
			'prerelease'      => array( '1.3.0-beta.1', "\n- A beta thing.", array( '--prerelease', '--notes-file', '{notes}' ) ),
		);
	}

	#[DataProvider( 'provide_release_notes' )]
	public function test_the_release_publishes_the_build_s_notes( string $version, string $notes, array $notes_arguments ): void {
		$this->write_executable( 'bin/gh', "#!/usr/bin/env bash\nprintf '%s\\n' \"\$@\" > \"\$HOME/gh-arguments\"\n" );
		\mkdir( $this->work_dir . '/runner-temp' );

		$result = $this->run_step(
			'reusable-release.yml',
			'release',
			'Create the GitHub release',
			array(
				'GH_TOKEN'          => 'token',
				'RELEASE_NOTES'     => $notes,
				'VERSION'           => $version,
				'RUNNER_TEMP'       => $this->work_dir . '/runner-temp',
				'GITHUB_REPOSITORY' => 'acme/acme-plugin',
				'GITHUB_REF_NAME'   => "v$version",
				'PLUGIN_SLUG'       => 'acme-plugin',
			)
		);

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame(
			array( 'release', 'create', "v$version", './dist/acme-plugin.zip', '--repo', 'acme/acme-plugin', '--verify-tag', ...\str_replace( '{notes}', $this->work_dir . '/runner-temp/release-notes.md', $notes_arguments ) ),
			\file( $this->work_dir . '/gh-arguments', \FILE_IGNORE_NEW_LINES )
		);
		if ( '' !== $notes ) {
			self::assertSame( "$notes\n", \file_get_contents( $this->work_dir . '/runner-temp/release-notes.md' ) );
		}
	}

	public static function provide_deploy_refs(): array {
		return array(
			'stable-tag'     => array( 'v1.2.3', 0 ),
			'prerelease-tag' => array( 'v1.3.0-beta.1', 1 ),
			'branch'         => array( 'trunk', 1 ),
		);
	}

	#[DataProvider( 'provide_deploy_refs' )]
	public function test_the_wp_org_deploy_runs_only_from_a_stable_version_tag( string $ref_name, int $expected_status ): void {
		$result = $this->run_step( 'reusable-release.yml', 'wp-org', 'Verify the version tag before the deploy', array( 'REF_NAME' => $ref_name ) );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::Refusing to deploy/m', $result['output'] );
		}
	}

	public static function provide_asset_changes(): array {
		return array(
			'none'                => array( array(), 0 ),
			'no-assets-directory' => array( null, 0 ),
			'a-changed-file'      => array( array( 'banner-772x250.png' => 'another banner' ), 1 ),
			'an-added-file'       => array( array( 'icon-256x256.png' => 'icon' ), 1 ),
		);
	}

	#[DataProvider( 'provide_asset_changes' )]
	public function test_the_wp_org_deploy_ships_only_the_assets_the_build_packed( ?array $changes, int $expected_status ): void {
		if ( null !== $changes ) {
			$this->write_project(
				array(
					'.wordpress-org/banner-772x250.png' => 'banner',
					'.wordpress-org/screenshots/screenshot-1.png' => 'screenshot',
				)
			);
		}

		$packed = $this->run_build_step( 'Prepare the wp.org assets artifact', array() );
		self::assertSame( 0, $packed['status'], $packed['output'] );
		self::assertArrayHasKey( 'assets-digest', $packed['outputs'] );

		$this->write_archive( array( 'main.php' ) );
		\mkdir( $this->work_dir . '/project/dist' );
		\rename( $this->work_dir . '/project/acme-plugin.zip', $this->work_dir . '/project/dist/acme-plugin.zip' );
		\rename( $this->work_dir . '/project/wp-org-assets-artifact', $this->work_dir . '/project/wp-org-assets' );
		foreach ( $changes ?? array() as $file => $contents ) {
			\file_put_contents( $this->work_dir . '/project/wp-org-assets/' . $file, $contents );
		}

		$result = $this->run_step(
			'reusable-release.yml',
			'wp-org',
			'Verify the artifact digest',
			array(
				'PLUGIN_SLUG'            => 'acme-plugin',
				'EXPECTED_DIGEST'        => (string) \hash_file( 'sha256', $this->work_dir . '/project/dist/acme-plugin.zip' ),
				'EXPECTED_ASSETS_DIGEST' => $packed['outputs']['assets-digest'],
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		if ( 1 === $expected_status ) {
			self::assertMatchesRegularExpression( '/^::error::wp\.org assets digest mismatch/m', $result['output'] );
		}
	}

	public function test_the_assets_artifact_packs_only_what_the_upload_keeps(): void {
		$this->write_project(
			array(
				'.wordpress-org/banner-772x250.png'   => 'banner',
				'.wordpress-org/.gitkeep'             => '',
				'.wordpress-org/.thumbnails/x.png'    => 'thumbnail',
				'.wordpress-org/screenshots/.gitkeep' => '',
			)
		);
		\symlink( 'banner-772x250.png', $this->work_dir . '/project/.wordpress-org/icon-256x256.png' );

		$packed = $this->run_build_step( 'Prepare the wp.org assets artifact', array() );
		self::assertSame( 0, $packed['status'], $packed['output'] );

		$files = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->work_dir . '/project/wp-org-assets-artifact', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			self::assertFalse( \is_link( (string) $file ), "$file is a symbolic link." );
			$files[] = \substr( (string) $file, \strlen( $this->work_dir . '/project/wp-org-assets-artifact/' ) );
		}

		\sort( $files );

		self::assertSame( array( '__artifact_keep__', 'banner-772x250.png', 'icon-256x256.png' ), $files );
	}

	public static function provide_archived_main_files(): array {
		return array(
			'main-file-shipped'     => array( array( 'main.php' ), 'false', 0 ),
			'main-file-missing'     => array( array( 'other.php' ), 'false', 1 ),
			'wp-org-with-readme'    => array( array( 'main.php', 'readme.txt' ), 'true', 0 ),
			'wp-org-without-readme' => array( array( 'main.php' ), 'true', 1 ),
		);
	}

	#[DataProvider( 'provide_archived_main_files' )]
	public function test_the_archive_must_ship_the_main_plugin_file_and_a_wp_org_readme( array $archived, string $wp_org, int $expected_status ): void {
		$this->write_archive( $archived );

		$result = $this->run_build_step( 'Assert the archive holds the required files', array( 'WP_ORG' => $wp_org ) );

		self::assertSame( $expected_status, $result['status'], $result['output'] );
	}

	public function test_the_release_tools_install_from_their_lock_outside_the_workspace(): void {
		$this->write_project( array( '.release-tools/php/release/composer.lock' => '{"packages": []}' ) );
		$this->write_executable( 'bin/composer', "#!/usr/bin/env bash\necho \"\$*\" >> \"\$HOME/composer-calls\"\n" );
		\mkdir( $this->work_dir . '/runner-temp' );

		$result = $this->run_build_step( 'Install the release tools', array() );

		self::assertSame( 0, $result['status'], $result['output'] );
		$tools = $this->work_dir . '/runner-temp/release-tools/php/release';
		self::assertSame( "install --working-dir=$tools --no-interaction --no-progress --prefer-dist --ignore-platform-req=php+\n", \file_get_contents( $this->work_dir . '/composer-calls' ) );
		self::assertFileExists( "$tools/composer.lock" );
		self::assertDirectoryDoesNotExist( $this->work_dir . '/project/.release-tools' );
		self::assertSame( array( "$tools/vendor/bin" ), $result['path'] );
	}

	public function test_both_digests_are_recorded_before_plugin_check_runs(): void {
		$order = array( 'Record the archive digest', 'Prepare the wp.org assets artifact', 'Run Plugin Check' );

		self::assertSame( $order, self::step_order( self::job( 'reusable-release.yml', 'build' ), $order ) );
	}

	public static function provide_wp_env_config_files(): array {
		return array(
			'default-config' => array( '', 'start' ),
			'named-config'   => array( '.wp-env.tests.json', 'start --config .wp-env.tests.json' ),
		);
	}

	#[DataProvider( 'provide_wp_env_config_files' )]
	public function test_wp_env_gets_a_config_flag_only_for_a_named_file( string $config_file, string $expected_arguments ): void {
		$this->write_executable( 'project/node_modules/.bin/wp-env', "#!/usr/bin/env bash\necho \"\$*\" > wp-env-arguments\n" );

		$result = $this->run_step( 'reusable-release.yml', 'test', 'Start wp-env', array( 'WP_ENV_CONFIG_FILE' => $config_file ) );

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( "$expected_arguments\n", \file_get_contents( $this->work_dir . '/project/wp-env-arguments' ) );
	}

	public static function provide_artifact_redirects(): array {
		$built    = array( 'wp-content/plugins/acme-plugin' => '/built/acme-plugin' );
		$redirect = array(
			'core'     => null,
			'mappings' => $built,
		);

		return array(
			'standard-config'               => array(
				'',
				null,
				$redirect + array(
					'env' => array(
						'development' => $redirect,
						'tests'       => $redirect,
					),
				),
			),
			'named-config-with-an-override' => array(
				'.wp-env.tests.json',
				array(
					'config'   => array( 'WP_DEBUG' => true ),
					'mappings' => array( 'wp-content/plugins/woocommerce' => './woocommerce' ),
					'env'      => array( 'tests' => array( 'port' => 8899 ) ),
				),
				array(
					'core'     => null,
					'config'   => array( 'WP_DEBUG' => true ),
					'mappings' => array( 'wp-content/plugins/woocommerce' => './woocommerce' ) + $built,
					'env'      => array(
						'development' => $redirect,
						'tests'       => array( 'port' => 8899 ) + $redirect,
					),
				),
			),
		);
	}

	#[DataProvider( 'provide_artifact_redirects' )]
	public function test_the_artifact_redirect_joins_the_config_s_override( string $config_file, ?array $override, array $expected ): void {
		$config = '' === $config_file ? '.wp-env.json' : $config_file;
		$files  = array( $config => (string) \json_encode( array( 'mappings' => array( 'wp-content/plugins/acme-plugin' => '.' ) ) ) );
		if ( ! \is_null( $override ) ) {
			$files[ \substr( $config, 0, -5 ) . '.override.json' ] = (string) \json_encode( $override );
		}

		$this->write_project( $files );

		$result = $this->run_step(
			'reusable-release.yml',
			'test',
			'Point wp-env at the built artifact',
			array(
				'PLUGIN_SLUG'        => 'acme-plugin',
				'WP_ENV_CONFIG_FILE' => $config_file,
				'BUILT_PATH'         => '/built/acme-plugin',
			)
		);

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertJsonStringEqualsJsonString( (string) \json_encode( $expected ), (string) \file_get_contents( $this->work_dir . '/project/' . \substr( $config, 0, -5 ) . '.override.json' ) );
	}

	public function test_the_site_is_requested_at_the_url_wp_env_reports(): void {
		$this->write_executable( 'project/node_modules/.bin/wp-env', "#!/usr/bin/env bash\necho \"\$*\" > wp-env-arguments\necho '{\"status\": \"running\", \"urls\": {\"development\": \"http://localhost:8822\"}}'\n" );
		$this->stub_curl( '', '' );

		$result = $this->run_step( 'reusable-release.yml', 'test', 'Assert the site serves', array( 'WP_ENV_CONFIG_FILE' => '.wp-env.tests.json' ) );

		self::assertSame( 0, $result['status'], $result['output'] );
		self::assertSame( "status --json --config .wp-env.tests.json\n", \file_get_contents( $this->work_dir . '/project/wp-env-arguments' ) );
		self::assertStringEndsWith( ' http://localhost:8822', $this->curl_calls()[0] ?? '' );
	}

	public function test_a_site_that_does_not_run_fails_the_release(): void {
		$this->write_executable( 'project/node_modules/.bin/wp-env', "#!/usr/bin/env bash\necho '{\"status\": \"uninitialized\"}'\n" );
		$this->stub_curl( '', '' );

		$result = $this->run_step( 'reusable-release.yml', 'test', 'Assert the site serves', array( 'WP_ENV_CONFIG_FILE' => '' ) );

		self::assertSame( 1, $result['status'], $result['output'] );
		self::assertStringContainsString( '::error::wp-env reports no URL', $result['output'] );
	}

	public static function provide_activations(): array {
		return array(
			'built-version-is-active'     => array( array(), 'false', '1.2.3', 0, 'Active plugin version: 1.2.3 (expected 1.2.3)' ),
			'another-version-is-active'   => array( array(), 'false', '9.9.9', 1, 'Active plugin version: 1.2.3 (expected 9.9.9)' ),
			'source-with-composer-json'   => array( array( 'composer.json' ), 'false', '1.2.3', 1, 'serving the source tree' ),
			'source-with-tests'           => array( array( 'tests/ExampleTest.php' ), 'false', '1.2.3', 1, 'serving the source tree' ),
			'scoped-without-its-autoload' => array( array(), 'true', '1.2.3', 1, '' ),
			'scoped-with-its-autoload'    => array( array( 'vendor-prefixed/scoper-autoload.php' ), 'true', '1.2.3', 0, 'Active plugin version: 1.2.3 (expected 1.2.3)' ),
		);
	}

	#[DataProvider( 'provide_activations' )]
	public function test_only_the_built_artifact_at_the_built_version_activates( array $mounted, string $requires_scoped, string $expected_version, int $expected_status, string $named ): void {
		$this->write_project( \array_fill_keys( \array_map( static fn ( string $file ): string => "wp-content/plugins/acme-plugin/$file", $mounted ), '' ) );
		// Like wp-env's own run, the stub consumes the first -- and appends the arguments after it to the command.
		$wp_env = <<<'BASH'
			#!/usr/bin/env bash
			until [ "$1" = run ]; do shift; done
			shift 2
			command=()
			for argument in "$@"; do
				if [ -z "$dashed" ] && [ "$argument" = -- ]; then dashed=1; continue; fi
				command+=( "$argument" )
			done
			exec "${command[@]}"
			BASH;
		$this->write_executable( 'project/node_modules/.bin/wp-env', $wp_env );
		$wp = <<<'BASH'
			#!/usr/bin/env bash
			case "$*" in
				'plugin activate acme-plugin') ;;
				'plugin get acme-plugin --field=version') echo 1.2.3 ;;
				*) echo "Error: The '$3' plugin could not be found." >&2; exit 1 ;;
			esac
			BASH;
		$this->write_executable( 'bin/wp', $wp );

		$result = $this->run_step(
			'reusable-release.yml',
			'test',
			'Activate the built artifact',
			array(
				'PLUGIN_SLUG'        => 'acme-plugin',
				'WP_ENV_CONFIG_FILE' => '.wp-env.tests.json',
				'REQUIRES_SCOPED'    => $requires_scoped,
				'VERSION'            => $expected_version,
			)
		);

		self::assertSame( $expected_status, $result['status'], $result['output'] );
		self::assertStringContainsString( $named, $result['output'] );
	}

	protected function write_archive( array $files ): void {
		$stage = $this->work_dir . '/stage/acme-plugin';
		foreach ( $files as $file ) {
			if ( ! \is_dir( \dirname( "$stage/$file" ) ) ) {
				\mkdir( \dirname( "$stage/$file" ), 0777, true );
			}

			\file_put_contents( "$stage/$file", "<?php\n" );
		}

		\file_put_contents( $this->work_dir . '/stage/entries', \implode( "\n", \array_map( static fn ( string $file ): string => "acme-plugin/$file", $files ) ) . "\n" );
		\exec( \sprintf( 'cd %s && zip -q %s -@ < entries', \escapeshellarg( $this->work_dir . '/stage' ), \escapeshellarg( $this->work_dir . '/project/acme-plugin.zip' ) ), $output, $zip_status );
		self::assertSame( 0, $zip_status, \implode( "\n", $output ) );
	}

	protected static function workflow_run( string $path, array $overrides = array() ): array {
		return $overrides + array(
			'path'       => $path,
			'event'      => 'push',
			'conclusion' => 'success',
			'head_sha'   => 'abc123',
		);
	}

	protected function write_release_tools(): void {
		$tools = $this->work_dir . '/runner-temp/release-tools/php/release';
		\mkdir( "$tools/vendor", 0777, true );
		\copy( __DIR__ . '/../../php/release/verify-headers.php', "$tools/verify-headers.php" );
		\file_put_contents( "$tools/vendor/autoload.php", '<?php require ' . \var_export( __DIR__ . '/../../vendor/autoload.php', true ) . ';' );
	}

	protected function run_build_step( string $name, array $env ): array {
		return $this->run_step(
			'reusable-release.yml',
			'build',
			$name,
			$env + array(
				'PLUGIN_SLUG' => 'acme-plugin',
				'ENTRY_FILE'  => 'main.php',
				'RUNNER_TEMP' => $this->work_dir . '/runner-temp',
			)
		);
	}

	protected static function plugin_header( array $headers ): string {
		$header = "<?php\n/**\n * Plugin Name: Acme Plugin\n";
		foreach ( $headers as $name => $value ) {
			$header .= " * $name: $value\n";
		}

		return $header . " */\n";
	}
}
