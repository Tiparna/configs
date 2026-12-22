<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PhpcsProfilesTest extends TestCase {
	protected const string RULESET_DIR = __DIR__ . '/../../php/quality-assurance';

	protected string $scan_dir;

	#[\Override]
	protected function setUp(): void {
		$this->scan_dir = ( \realpath( \sys_get_temp_dir() ) ?: \sys_get_temp_dir() ) . '/wp-configs-phpcs-' . \uniqid();
		\mkdir( $this->scan_dir );
	}

	#[\Override]
	protected function tearDown(): void {
		new Filesystem()->remove( $this->scan_dir );
	}

	public static function provide_profiles(): array {
		return array(
			'production' => array( 'phpcs.dist.xml' ),
			'tests'      => array( 'phpcs.tests.dist.xml' ),
		);
	}

	#[DataProvider( 'provide_profiles' )]
	public function test_profile_excludes_vendor_directories_case_sensitively( string $profile ): void {
		foreach ( array( 'vendor', 'vendor-prefixed', 'src/Vendor' ) as $dir ) {
			\mkdir( $this->scan_dir . '/' . $dir, 0777, true );
			\file_put_contents( $this->scan_dir . '/' . $dir . '/x.php', "<?php declare( strict_types=1 );\n\n\$a = [];\n" );
		}

		self::assertSame( array( 'src/Vendor/x.php' ), \array_keys( $this->scan( self::RULESET_DIR . '/' . $profile ) ) );
	}

	public function test_production_profile_scans_a_project_s_own_files_and_skips_tooling_and_generated_ones(): void {
		$scanned = array( 'includes/class-asset.php', 'patterns/example.php', 'src/Asset.php', 'src/Bin/Command.php', 'src/ScriptAsset.php', 'src/Search/Index.php', 'src/Tests/Harness.php', 'src/Vendor/Payout.php' );
		$skipped = array( 'bin/tool.php', 'blocks/build/blocks-manifest.php', 'build/index.asset.php', 'languages/acme-de_DE.l10n.php', 'node_modules/lib.php', 'tests/lib.php', 'vendor/lib.php', 'vendor-prefixed/acme/lib.php' );
		foreach ( array( ...$scanned, ...$skipped ) as $file ) {
			if ( ! \is_dir( \dirname( $this->scan_dir . '/' . $file ) ) ) {
				\mkdir( \dirname( $this->scan_dir . '/' . $file ), 0777, true );
			}

			\file_put_contents( $this->scan_dir . '/' . $file, "<?php declare( strict_types=1 );\n\n\$a = [];\n" );
		}

		$reported = \array_keys( $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' ) );
		\sort( $reported );

		self::assertSame( $scanned, $reported );
	}

	public function test_tests_profile_scans_a_tests_directory_the_production_profile_skips(): void {
		\mkdir( $this->scan_dir . '/tests' );
		\file_put_contents( $this->scan_dir . '/tests/x.php', "<?php declare( strict_types=1 );\n\n\$a = [];\n" );

		self::assertSame( array( 'tests/x.php' ), \array_keys( $this->scan( self::RULESET_DIR . '/phpcs.tests.dist.xml' ) ) );
		self::assertSame( array(), $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' ) );
	}

	public function test_production_profile_accepts_slashes_between_hook_name_levels(): void {
		\file_put_contents( $this->scan_dir . '/slashes.php', "<?php declare( strict_types=1 );\n\ndo_action( 'acme/area/name_done' );\n" );
		\file_put_contents( $this->scan_dir . '/hyphens.php', "<?php declare( strict_types=1 );\n\ndo_action( 'acme-area-name' );\n" );

		$sources = $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' );

		self::assertArrayNotHasKey( 'slashes.php', $sources );
		self::assertArrayHasKey( 'WordPress.NamingConventions.ValidHookName.UseUnderscores', $sources['hyphens.php'] ?? array() );
	}

	public function test_production_profile_accepts_a_generic_type_over_its_erased_native_hint(): void {
		\file_put_contents( $this->scan_dir . '/generic.php', "<?php declare( strict_types=1 );\n/**\n * Probe.\n *\n * @package Acme\n */\n\n/**\n * Returns the class.\n *\n * @param class-string<\\Countable> \$class The class.\n *\n * @return string\n */\nfunction acme_probe( string \$class ): string {\n\treturn \$class;\n}\n" );

		self::assertArrayNotHasKey( 'Squiz.Commenting.FunctionComment.IncorrectTypeHint', $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' )['generic.php'] ?? array() );
	}

	public function test_production_profile_passes_a_plugin_that_follows_it(): void {
		new Filesystem()->mirror( __DIR__ . '/../Fixtures/plugin-stub', $this->scan_dir );
		\file_put_contents( $this->scan_dir . '/probe.php', "<?php declare( strict_types=1 );\n\n\$a = [];\n" );

		self::assertSame( array( 'probe.php' ), \array_keys( $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' ) ) );
	}

	public function test_production_profile_skips_docblock_sniffs_in_patterns_directories(): void {
		foreach ( array( 'patterns', 'src/Patterns' ) as $dir ) {
			\mkdir( $this->scan_dir . '/' . $dir, 0777, true );
			\file_put_contents( $this->scan_dir . '/' . $dir . '/x.php', "<?php declare( strict_types=1 );\n\nclass X {}\n" );
		}

		self::assertSame( array( 'src/Patterns/x.php' ), \array_keys( $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' ) ) );
	}

	public static function provide_silence_is_golden_stubs(): array {
		return array(
			'two-line-comment'  => array( "<?php\n// Silence is golden.\n" ),
			'same-line-comment' => array( "<?php // Silence is golden.\n" ),
		);
	}

	#[DataProvider( 'provide_silence_is_golden_stubs' )]
	public function test_production_profile_accepts_silence_is_golden_stubs( string $stub ): void {
		\mkdir( $this->scan_dir . '/assets' );
		\file_put_contents( $this->scan_dir . '/assets/index.php', $stub );

		self::assertSame( array(), $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' ) );
	}

	public function test_production_profile_lints_a_theme_index_file(): void {
		\mkdir( $this->scan_dir . '/theme' );
		\file_put_contents( $this->scan_dir . '/theme/index.php', "<?php\n\nget_header();\necho get_query_var( 'paged' );\nget_footer();\n" );

		self::assertArrayHasKey( 'WordPress.Security.EscapeOutput.OutputNotEscaped', $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' )['theme/index.php'] ?? array() );
	}

	public function test_production_profile_reports_unsanitized_input(): void {
		\file_put_contents( $this->scan_dir . '/input.php', "<?php declare( strict_types=1 );\n\n\$name = wp_unslash( \$_POST['name'] ?? '' );\n" );

		self::assertArrayHasKey( 'WordPress.Security.ValidatedSanitizedInput.InputNotSanitized', $this->scan( self::RULESET_DIR . '/phpcs.dist.xml' )['input.php'] ?? array() );
	}

	public static function provide_void_return_profiles(): array {
		return array(
			'production' => array( 'phpcs.dist.xml', true ),
			'tests'      => array( 'phpcs.tests.dist.xml', false ),
		);
	}

	#[DataProvider( 'provide_void_return_profiles' )]
	public function test_a_void_method_documents_its_return_in_production_code_only( string $profile, bool $required ): void {
		$header = "<?php declare( strict_types=1 );\n/**\n * Probe.\n *\n * @package Acme\n */\n\nnamespace Acme;\n\n/**\n * Probe.\n */\nfinal class Probe implements \\Countable {\n";
		\file_put_contents( $this->scan_dir . '/missing.php', $header . "\t/**\n\t * Does nothing.\n\t */\n\tpublic function run(): void {}\n}\n" );
		\file_put_contents( $this->scan_dir . '/exempt.php', $header . "\t/**\n\t * Constructor.\n\t */\n\tpublic function __construct() {}\n\n\t/**\n\t * {@inheritDoc}\n\t */\n\t#[\\Override]\n\tpublic function count(): int {\n\t\treturn 0;\n\t}\n\n\t/**\n\t * Does nothing.\n\t *\n\t * @return void\n\t */\n\tpublic function run(): void {}\n}\n" );

		$sources = $this->scan( self::RULESET_DIR . '/' . $profile );

		self::assertSame( $required, isset( $sources['missing.php']['Squiz.Commenting.FunctionComment.MissingReturn'] ) );
		self::assertArrayNotHasKey( 'Squiz.Commenting.FunctionComment.MissingReturn', $sources['exempt.php'] ?? array() );
	}

	public static function provide_floor_overrides(): array {
		$floors = '<config name="testVersion" value="7.4-"/><config name="minimum_wp_version" value="6.8"/>';

		return array(
			'shared-floors'                  => array( '', array(), false ),
			'config-in-the-consumer-ruleset' => array( $floors, array(), false ),
			'floors-ruleset-included-after'  => array( '<rule ref="./floors.xml"/>', array(), true ),
			'runtime-set'                    => array( '', array( '--runtime-set', 'testVersion', '7.4-', '--runtime-set', 'minimum_wp_version', '6.8' ), true ),
		);
	}

	#[DataProvider( 'provide_floor_overrides' )]
	public function test_a_consumer_lowers_the_floors_only_after_the_profile( string $after_profile, array $arguments, bool $lowered ): void {
		\file_put_contents( $this->scan_dir . '/floors.xml', '<?xml version="1.0"?><ruleset name="Floors"><config name="testVersion" value="7.4-"/><config name="minimum_wp_version" value="6.8"/></ruleset>' );
		\file_put_contents( $this->scan_dir . '/phpcs.xml', '<?xml version="1.0"?><ruleset name="Consumer"><rule ref="' . self::RULESET_DIR . '/phpcs.dist.xml"/>' . $after_profile . '</ruleset>' );
		\file_put_contents( $this->scan_dir . '/floors.php', "<?php declare( strict_types=1 );\n\nfunction acme_probe( mixed \$value ): void {\n\taddslashes_gpc( \$value );\n}\n" );

		$sources = $this->scan( $this->scan_dir . '/phpcs.xml', ...$arguments )['floors.php'] ?? array();

		self::assertSame( $lowered ? 'ERROR' : null, $sources['PHPCompatibility.FunctionDeclarations.NewParamTypeDeclarations.mixedFound'] ?? null );
		self::assertSame( $lowered ? 'WARNING' : 'ERROR', $sources['WordPress.WP.DeprecatedFunctions.addslashes_gpcFound'] ?? null );
	}

	protected function scan( string $standard, string ...$arguments ): array {
		$command = \sprintf(
			'%s %s -q --report=json --no-colors --no-cache --standard=%s --basepath=%s %s %s 2>&1',
			\escapeshellarg( \PHP_BINARY ),
			\escapeshellarg( __DIR__ . '/../../vendor/bin/phpcs' ),
			\escapeshellarg( $standard ),
			\escapeshellarg( $this->scan_dir ),
			\implode( ' ', \array_map( 'escapeshellarg', $arguments ) ),
			\escapeshellarg( $this->scan_dir )
		);
		$output  = (string) \shell_exec( $command );
		$report  = \json_decode( $output, true );
		self::assertIsArray( $report, $output );
		self::assertIsArray( $report['files'], $output );

		$sources = array();
		foreach ( $report['files'] as $file => $result ) {
			self::assertIsArray( $result );
			self::assertIsArray( $result['messages'] );
			foreach ( $result['messages'] as $message ) {
				self::assertIsArray( $message );
				self::assertIsString( $message['source'] );
				self::assertIsString( $message['type'] );
				$sources[ (string) $file ][ $message['source'] ] = $message['type'];
			}
		}

		return $sources;
	}
}
