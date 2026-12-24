<?php declare( strict_types=1 );

namespace Tiparna\Config\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Tiparna\Config\Composer\ScopePhpDependencies;
use Tiparna\Config\Tests\Support\RecordsInstalledPackagesTrait;

#[CoversClass( ScopePhpDependencies::class )]
final class ScopePhpDependenciesTest extends TestCase {
	use RecordsInstalledPackagesTrait;

	protected const string FIXTURE_DIR = __DIR__ . '/../Fixtures/scoping-project';

	protected const string VENDOR_DIR = __DIR__ . '/../../vendor';

	protected const array FIXTURE_PACKAGES = array( 'acme/commerce', 'acme/devtool', 'acme/legacy', 'acme/loader' );

	protected const array THIRD_PARTY_PACKAGES = array( 'laravel/serializable-closure', 'php-di/invoker', 'php-di/php-di', 'psr/container', 'psr/log' );

	protected const string SECTION = '/acme/commerce/src/SettingsSection.php';

	protected const string SECTION_RETURN = 'return \__(';

	protected static array $projects = array();

	protected static ?string $scoped_project = null;

	protected static string|false $columns = false;

	#[\Override]
	public static function setUpBeforeClass(): void {
		// A narrow terminal, the default on a CI runner, makes php-scoper wrap the failure messages it prints.
		self::$columns = \getenv( 'COLUMNS' );
		\putenv( 'COLUMNS=40' );
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		new Filesystem()->remove( self::$projects );
		self::$projects       = array();
		self::$scoped_project = null;
		\putenv( false === self::$columns ? 'COLUMNS' : 'COLUMNS=' . self::$columns );
	}

	public function test_named_packages_and_their_runtime_dependencies_are_scoped(): void {
		self::assertSame(
			array( 'acme/commerce', 'acme/legacy', 'acme/loader', 'laravel/serializable-closure', 'php-di/invoker', 'php-di/php-di', 'psr/container', 'psr/log' ),
			self::package_dirs( self::scoped_project() . '/vendor-prefixed' )
		);
		self::assertStringContainsString( 'namespace Acme\Scoped\Acme\Loader;', self::read( self::scoped_project() . '/vendor-prefixed/acme/loader/load.php' ) );
		self::assertDirectoryDoesNotExist( self::scoped_project() . '/vendor-prefixed/acme/commerce/tests' );
	}

	#[DataProvider( 'provide_single_vendor_closures' )]
	public function test_a_single_vendor_closure_still_nests_under_its_vendor_directory( array $names ): void {
		$project = self::make_project( $names );
		new Filesystem()->mirror( self::VENDOR_DIR . '/psr/log', $project . '/vendor-prefixed/psr/log' );

		ScopePhpDependencies::scope( $project );

		self::assertSame( array( 'acme', 'scoper-autoload.php' ), self::entries( $project . '/vendor-prefixed' ) );
		self::assertSame( $names, self::package_dirs( $project . '/vendor-prefixed' ) );
	}

	public static function provide_single_vendor_closures(): array {
		return array(
			'one-package' => array( array( 'acme/loader' ) ),
			'one-vendor'  => array( array( 'acme/legacy', 'acme/loader' ) ),
		);
	}

	public function test_non_php_files_ship_with_their_package(): void {
		self::assertFileEquals(
			self::FIXTURE_DIR . '/packages/commerce/resources/notice.css',
			self::scoped_project() . '/vendor-prefixed/acme/commerce/resources/notice.css'
		);
	}

	public function test_scoped_autoload_loads_prefixed_classes_and_files_without_global_aliases(): void {
		$project = self::scoped_project();
		$probe   = <<<'PHP'
			<?php
			namespace Automattic\WooCommerce\Admin\Settings {
				abstract class SettingsSection {}
			}
			namespace {
				require %s;
				require %s;
				echo json_encode(
					array(
						interface_exists( 'Acme\Scoped\Psr\Log\LoggerInterface' ),
						class_exists( 'Acme\Scoped\LegacyRenderer' ),
						class_exists( 'Acme\Scoped\LegacyCanvas' ),
						class_exists( 'Acme\Scoped\AcmeLegacy_Config' ),
						class_exists( 'Acme\Scoped\DI\ContainerBuilder' ),
						function_exists( 'Acme\Scoped\DI\create' ),
						function_exists( 'Acme\Scoped\Acme\Commerce\get_label_prefix' ),
						get_class( \Acme\Scoped\Acme\Commerce\SettingsSection::format( 'Csv' ) ),
						class_exists( 'LegacyRenderer', false ),
						class_exists( 'AcmeLegacy_Config', false ),
					)
				);
			}
			PHP;
		\file_put_contents( $project . '/autoload-probe.php', \sprintf( $probe, \var_export( self::VENDOR_DIR . '/composer/ClassLoader.php', true ), \var_export( $project . '/vendor-prefixed/scoper-autoload.php', true ) ) );

		\exec( \escapeshellarg( \PHP_BINARY ) . ' ' . \escapeshellarg( $project . '/autoload-probe.php' ) . ' 2>&1', $output, $exit_code );

		self::assertSame( 0, $exit_code, \implode( "\n", $output ) );
		self::assertSame( '[true,true,true,true,true,true,true,"Acme\\\\Scoped\\\\Acme\\\\Commerce\\\\Formats\\\\Csv",false,false]', \implode( "\n", $output ) );
	}

	public function test_the_autoload_includes_every_listed_file_and_skips_a_listed_path_not_shipped(): void {
		$project  = self::make_project( array( 'acme/commerce' ) );
		$package  = $project . '/vendor/acme/commerce';
		$manifest = self::decode( $package . '/composer.json' );
		self::assertIsArray( $manifest['autoload'] );
		$manifest['autoload']['files']    = array( 'functions.php', 'helpers.php' );
		$manifest['autoload']['classmap'] = array( 'lib/', 'generated/' );
		\file_put_contents( $package . '/composer.json', \json_encode( $manifest, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES ) );
		\file_put_contents( $package . '/helpers.php', "<?php\n\nnamespace Acme\\Commerce;\n\nfunction get_helper_label(): string {\n\treturn 'helper';\n}\n" );

		ScopePhpDependencies::scope( $project );

		$autoload = self::read( $project . '/vendor-prefixed/scoper-autoload.php' );
		self::assertStringContainsString( "require_once __DIR__ . '/acme/commerce/functions.php';\nrequire_once __DIR__ . '/acme/commerce/helpers.php';\n", $autoload );
		self::assertStringContainsString( "'Acme\\\\Scoped\\\\LegacyRenderer'", $autoload );
	}

	public function test_scope_run_scopes_only_on_a_development_install(): void {
		$project = self::make_project( array( 'acme/legacy' ), array( 'text-domain' => null ) );

		$manifest = self::decode( $project . '/composer.json' );
		self::assertIsArray( $manifest['autoload'] );
		$manifest['autoload']['psr-4'] = array( 'Tiparna\\Config\\Composer\\' => __DIR__ . '/../../php/composer/' );
		$manifest['scripts']           = array( 'post-autoload-dump' => ScopePhpDependencies::class . '::postAutoloadDump' );
		\file_put_contents( $project . '/composer.json', \json_encode( $manifest, \JSON_THROW_ON_ERROR ) );

		// Composer loads the older libraries it bundles before the project's, so only its own process shows a method they lack. A Composer script finds the copy in vendor/bin first, which bundles none.
		$composer = \getenv( 'COMPOSER_BINARY' ) ?: 'composer';
		$command  = \sprintf( 'COMPOSER=%s COMPOSER_VENDOR_DIR=%s %s run-script post-autoload-dump --no-interaction --no-plugins', \escapeshellarg( $project . '/composer.json' ), \escapeshellarg( self::VENDOR_DIR ), \escapeshellarg( $composer ) );

		\exec( "$command --no-dev 2>&1", $output, $exit_code );
		self::assertSame( 0, $exit_code, \implode( "\n", $output ) );
		self::assertDirectoryDoesNotExist( $project . '/vendor-prefixed' );

		\exec( "$command --dev 2>&1", $output, $exit_code );
		self::assertSame( 0, $exit_code, \implode( "\n", $output ) );
		self::assertFileExists( $project . '/vendor-prefixed/acme/legacy/library/AcmeLegacy/Config.php' );
	}


	public function test_the_classmap_skips_paths_excluded_from_it(): void {
		$autoload = self::read( self::scoped_project() . '/vendor-prefixed/scoper-autoload.php' );

		self::assertStringContainsString( "'Acme\\\\Scoped\\\\AcmeLegacy_Config' => __DIR__ . '/acme/legacy/library/AcmeLegacy/Config.php'", $autoload );
		self::assertStringNotContainsString( 'AcmeLegacy_Language_en', $autoload );
		self::assertStringNotContainsString( 'AcmeLegacy_Locale_de', $autoload );
		self::assertStringContainsString( "'Acme\\\\Scoped\\\\AcmeLegacy_LocaleData'", $autoload );
		self::assertStringContainsString( "'Acme\\\\Scoped\\\\AcmeLegacy_Extra' => __DIR__ . '/acme/legacy/plugins/extra/Extra.php'", $autoload );
		\preg_match_all( "/^\\t'([^']+)' => __DIR__/m", $autoload, $classes );
		$sorted = $classes[1];
		\sort( $sorted );
		self::assertSame( $sorted, $classes[1] );
	}

	public function test_php_di_keeps_its_template_and_optional_proxies_and_compares_prefixed_names(): void {
		$php_di   = self::scoped_project() . '/vendor-prefixed/php-di/php-di/src';
		$resolver = self::read( $php_di . '/Invoker/FactoryParameterResolver.php' );

		self::assertStringContainsString( "'Acme\\Scoped\\Psr\\Container\\ContainerInterface'", $resolver );
		self::assertStringContainsString( "'Acme\\Scoped\\DI\\Factory\\RequestedEntry'", $resolver );
		self::assertStringContainsString( 'use ProxyManager\\', self::read( $php_di . '/Proxy/ProxyFactory.php' ) );
		self::assertFileEquals( self::VENDOR_DIR . '/php-di/php-di/src/Compiler/Template.php', $php_di . '/Compiler/Template.php' );
	}

	public function test_host_symbols_stay_global_and_strings_take_the_text_domain(): void {
		$section = self::read( self::scoped_project() . '/vendor-prefixed' . self::SECTION );

		self::assertStringContainsString( 'extends \Automattic\WooCommerce\Admin\Settings\SettingsSection', $section );
		self::assertStringContainsString( '\wc_get_logger()', $section );
		self::assertStringContainsString( '\as_enqueue_async_action(', $section );
		self::assertStringContainsString( '\host_plugin_setting()', $section );
		self::assertStringContainsString( "'Automattic\\WooCommerce\\Utilities\\OrderUtil'", $section );
		self::assertStringContainsString( "\\__('Commerce', 'acme-text-domain')", $section );
		self::assertStringNotContainsString( 'acme-commerce', $section );
	}

	public function test_a_dropped_package_and_its_symbols_stay_global(): void {
		$project = self::make_project( array( 'acme/commerce', '!psr/log' ) );

		ScopePhpDependencies::scope( $project );

		self::assertNotContains( 'psr/log', self::package_dirs( $project . '/vendor-prefixed' ) );
		self::assertStringContainsString( 'use Psr\Log\LoggerInterface;', self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	#[DataProvider( 'provide_functions_the_run_leaves_global' )]
	public function test_scope_run_passes_the_check_php_scoper_adds_to_a_guard_of_a_global_function( string $function, string $prefixed_copy ): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, "if ( ! \\function_exists( '$function' ) ) { return ''; }" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "!\\function_exists('$prefixed_copy')", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public static function provide_functions_the_run_leaves_global(): array {
		return array(
			'wordpress-function'        => array( 'get_plugin_data', 'Acme\Scoped\get_plugin_data' ),
			'mixed-case-function'       => array( 'balanceTags', 'Acme\Scoped\balanceTags' ),
			'action-scheduler-function' => array( 'as_enqueue_future_action', 'Acme\Scoped\as_enqueue_future_action' ),
			'stubs-declared-function'   => array( 'host_plugin_setting', 'Acme\Scoped\host_plugin_setting' ),
			'php-function'              => array( 'mb_str_pad', 'Acme\Scoped\mb_str_pad' ),
			// php-scoper prefixes the leading backslash too, and php-parser prints the two backslashes it leaves as four.
			'leading-backslash'         => array( '\\\\get_plugin_data', 'Acme\Scoped\\\\\\\\get_plugin_data' ),
		);
	}

	#[DataProvider( 'provide_exclusions_a_project_adds' )]
	public function test_scope_run_passes_the_check_php_scoper_adds_to_a_guard_of_a_function_the_project_excludes( string $exclusion, string $function ): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::extend_config( $project, "\$config['exclude-functions'][] = '$exclusion';" );
		self::add_to_section( $project, "if ( ! \\function_exists( '$function' ) ) { return ''; }" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "!\\function_exists('Acme\\Scoped\\$function')", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public static function provide_exclusions_a_project_adds(): array {
		return array(
			'name'           => array( 'acme_host_setting', 'acme_host_setting' ),
			'qualified-name' => array( '\\acme_host_setting', 'acme_host_setting' ),
			'pattern'        => array( '/^Acme_Host_/', 'acme_host_feature' ),
			'hash-pattern'   => array( '#^Acme_Host_#', 'acme_host_feature' ),
			'cased-pattern'  => array( '/^(?-i:Acme_Host_)/', 'Acme_Host_feature' ),
		);
	}

	public function test_scope_run_checks_its_own_prefix_whatever_variables_the_config_sets(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::extend_config( $project, "\$prefix = 'Unrelated';" );
		self::add_to_section( $project, '\wc_get_future_feature();' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( 'Acme\Scoped\wc_get_future_feature' );

		ScopePhpDependencies::scope( $project );
	}

	#[DataProvider( 'provide_incomplete_text_domains' )]
	public function test_scope_run_fails_without_a_text_domain_when_a_package_declares_one( array $extra ): void {
		$project = self::make_project( array( 'acme/commerce' ), $extra );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringStartsWith( "php-scoper failed:\n", $exception->getMessage() );
			self::assertStringContainsString( 'extra.text-domain', $exception->getMessage() );
		}

		self::assertFileExists( $project . '/vendor-prefixed/scoper-autoload.php' );
	}

	public static function provide_incomplete_text_domains(): array {
		return array(
			'missing' => array( array( 'text-domain' => null ) ),
			'empty'   => array( array( 'text-domain' => '' ) ),
			'false'   => array( array( 'text-domain' => false ) ),
		);
	}

	public function test_a_project_that_scopes_no_declaring_package_needs_no_text_domain(): void {
		$project = self::make_project( array( 'acme/legacy' ), array( 'text-domain' => null ) );

		ScopePhpDependencies::scope( $project );

		self::assertSame( array( 'acme/legacy' ), self::package_dirs( $project . '/vendor-prefixed' ) );
	}

	public function test_a_php_scoper_run_that_dies_leaves_no_partial_build(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::extend_config( $project, "\$config['patchers'][] = static fn ( string \$file_path, string \$prefix, string \$contents ): string => str_ends_with( \$file_path, 'SettingsSection.php' ) ? exit( 1 ) : \$contents;" );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringStartsWith( "php-scoper failed:\n", $exception->getMessage() );
		}

		self::assertDirectoryDoesNotExist( $project . '/vendor-prefixed.tmp' );
	}


	#[DataProvider( 'provide_missing_stubs' )]
	public function test_scope_run_fails_when_declared_stubs_are_missing( string $manifest, string $search, string $replace, string $absent ): void {
		$project  = self::make_project( array( 'acme/commerce' ) );
		$manifest = $project . $manifest;
		\file_put_contents( $manifest, \str_replace( $search, $replace, self::read( $manifest ) ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( $absent );

		ScopePhpDependencies::scope( $project );
	}

	public static function provide_missing_stubs(): array {
		return array(
			'package-declared-package' => array( '/vendor/acme/commerce/composer.json', '"php-stubs/woocommerce-stubs",', '"acme/absent-stubs",', 'acme/absent-stubs' ),
			'project-declared-file'    => array( '/composer.json', './stubs/host-plugin.php', './stubs/absent.php', './stubs/absent.php' ),
		);
	}

	#[DataProvider( 'provide_undeclared_prefixed_names' )]
	public function test_scope_run_fails_on_a_prefixed_name_the_scoped_code_does_not_declare( string $code, string $name, string $before = self::SECTION_RETURN ): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, $code, $before );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringStartsWith( 'No scoped package declares these prefixed names', $exception->getMessage() );
			self::assertMatchesRegularExpression( '/\n' . \preg_quote( $name . ' in ', '/' ) . '.+SettingsSection\.php:\d+$/m', $exception->getMessage() );
		}

		self::assertStringContainsString( "'Acme\\\\Scoped\\\\Acme\\\\Commerce\\\\SettingsSection'", self::read( $project . '/vendor-prefixed/scoper-autoload.php' ) );
	}

	public static function provide_undeclared_prefixed_names(): array {
		$import = 'use Psr\Log\LoggerInterface;';
		return array(
			'function-newer-than-the-stubs'   => array( '\wc_get_future_feature();', 'Acme\Scoped\wc_get_future_feature' ),
			'class-string-newer-than-stubs'   => array( "\\class_exists( 'WC_Future_Feature' );", 'Acme\Scoped\WC_Future_Feature' ),
			'namespace-import-of-a-host'      => array( 'use Automattic\WooCommerce\Future\Feature;', 'Acme\Scoped\Automattic\WooCommerce\Future\Feature', $import ),
			'escape-sequence-taken-for-class' => array( "\$line_break = '\\\\r\\\\n';", 'Acme\Scoped\r\n' ),
			'code-in-a-php-nowdoc'            => array( "\$code = <<<'PHP'\n<?php \\wc_get_future_feature();\nPHP;", 'Acme\Scoped\wc_get_future_feature' ),
			'group-use-of-a-host'             => array( 'use Automattic\WooCommerce\Future\{Feature};', 'Acme\Scoped\Automattic\WooCommerce\Future\Feature', $import ),
			'guard-newer-than-the-stubs'      => array( "if ( ! \\function_exists( 'wc_get_future_feature' ) ) { return ''; }", 'Acme\Scoped\wc_get_future_feature' ),
			'class-named-like-a-function'     => array( 'new \Date();', 'Acme\Scoped\Date' ),
			'callable-of-a-php-function'      => array( "\\add_action( 'init', 'Brotli\\compress' );", 'Acme\Scoped\Brotli\compress' ),
			'uppercased-function-exists'      => array( "\\FUNCTION_EXISTS( 'Brotli\\compress' );", 'Acme\Scoped\Brotli\compress' ),
			'nowdoc-after-a-blank-line'       => array( "\$code = <<<'PHP'\n\n<?php \\wc_get_future_feature();\nPHP;", 'Acme\Scoped\wc_get_future_feature' ),
			'class-in-a-constant-string'      => array( "\\constant( 'Automattic\\\\WooCommerce\\\\Future\\\\Feature::FLAG' );", 'Acme\Scoped\Automattic\WooCommerce\Future\Feature' ),
			'function-taken-for-a-class'      => array( 'new \Acme\Commerce\get_label_prefix();', 'Acme\Scoped\Acme\Commerce\get_label_prefix' ),
			'namespace-taken-for-a-class'     => array( 'new \Acme\Commerce\Formats();', 'Acme\Scoped\Acme\Commerce\Formats' ),
			'constant-in-another-case'        => array( '$label = \Acme\Commerce\Label;', 'Acme\Scoped\Acme\Commerce\Label' ),
			'function-imported-as-a-class'    => array( 'use Acme\Commerce\get_label_prefix;', 'Acme\Scoped\Acme\Commerce\get_label_prefix', $import ),
		);
	}

	public function test_scope_run_fails_when_a_declared_text_domain_survives_the_rewrite_and_keeps_the_previous_build(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		ScopePhpDependencies::scope( $project );
		$autoload = self::read( $project . '/vendor-prefixed/scoper-autoload.php' );
		$packages = self::package_dirs( $project . '/vendor-prefixed' );
		self::add_to_section( $project, "\$credit = 'Translated by acme-commerce';" );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringContainsString( "still contains the text domain 'acme-commerce'", $exception->getMessage() );
		}

		self::assertSame( $autoload, self::read( $project . '/vendor-prefixed/scoper-autoload.php' ) );
		self::assertSame( $packages, self::package_dirs( $project . '/vendor-prefixed' ) );
	}

	public function test_scope_run_reports_a_text_domain_quoted_inside_another_string(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, '$hint = \'Choose "acme-commerce" here\';' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( "still contains the text domain 'acme-commerce'" );

		ScopePhpDependencies::scope( $project );
	}

	public function test_a_double_quoted_text_domain_takes_the_project_s(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, '$other = \__( \'Other\', "acme-commerce" );' );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\\__('Other', 'acme-text-domain')", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public function test_a_text_domain_in_the_php_code_of_a_nowdoc_takes_the_project_s(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, "\$template = <<<'PHP'\n<?php return \\__( 'Other', 'acme-commerce' );\nPHP;" );

		ScopePhpDependencies::scope( $project );

		$scoped = self::read( $project . '/vendor-prefixed' . self::SECTION );
		self::assertStringContainsString( "'Other', 'acme-text-domain'", $scoped );
		self::assertStringNotContainsString( 'acme-commerce', $scoped );
	}

	public function test_a_package_keeps_the_text_domain_it_shares_with_the_project(): void {
		$project = self::make_project( array( 'acme/commerce' ), array( 'text-domain' => 'acme-commerce' ) );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\\__('Commerce', 'acme-commerce')", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public function test_a_host_class_under_a_scoped_package_s_namespace_stays_global_in_strings(): void {
		$project = self::make_project( array( 'acme/commerce' ), array( 'scoping-stubs' => array( './stubs/host-plugin.php', './stubs/gateway.php' ) ) );
		\file_put_contents( $project . '/stubs/gateway.php', "<?php\n\nnamespace Acme\\Commerce\\Gateway;\n\nclass Checkout {}\n" );
		self::add_to_section( $project, "\$checkout = 'Acme\\\\Commerce\\\\Gateway\\\\Checkout';" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\$checkout = 'Acme\\Commerce\\Gateway\\Checkout';", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public function test_a_scoped_package_s_namespace_string_is_prefixed_below_a_global_namespace(): void {
		$project = self::make_project( array( 'acme/commerce' ), array( 'scoping-stubs' => array( './stubs/host-plugin.php', './stubs/acme.php' ) ) );
		\file_put_contents( $project . '/stubs/acme.php', "<?php\n\nnamespace Acme;\n\nclass Host {}\n" );
		self::add_to_section( $project, "\$root = 'Acme\\\\Commerce\\\\';" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\$root = 'Acme\\\\Scoped\\\\Acme\\Commerce\\\\';", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	#[DataProvider( 'provide_symbols_stubs_declare_through_calls' )]
	public function test_a_symbol_a_stubs_file_declares_through_a_call_stays_global( string $stub, string $reference ): void {
		$project = self::make_project( array( 'acme/commerce' ), array( 'scoping-stubs' => array( './stubs/host-plugin.php', './stubs/calls.php' ) ) );
		\file_put_contents( $project . '/stubs/calls.php', "<?php\n\n$stub\n" );
		self::add_to_section( $project, "$reference;" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( $reference, self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public static function provide_symbols_stubs_declare_through_calls(): array {
		return array(
			'constant-of-an-uppercase-define' => array( "DEFINE( 'Host\\\\Plugin\\\\FLAG', 1 );", '$flag = \\Host\\Plugin\\FLAG' ),
			'alias-named-by-a-class-constant' => array( "class Host_Plugin_Real {}\nclass_alias( 'Host_Plugin_Real', \\Host\\Plugin\\Alias::class );", '$alias = new \\Host\\Plugin\\Alias()' ),
		);
	}

	public static function provide_namespaces_outside_the_prefix(): array {
		return array(
			'host-namespace'                    => array( 'PHPMailer\PHPMailer', null ),
			'namespace-that-starts-like-prefix' => array( 'Acme\ScopedMailer', 'Acme\ScopedMailer' ),
		);
	}

	#[DataProvider( 'provide_namespaces_outside_the_prefix' )]
	public function test_scope_run_fails_when_the_scoped_code_declares_a_class_outside_the_prefix( string $namespace, ?string $excluded ): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		\file_put_contents( $project . '/vendor/acme/commerce/lib/Mailer.php', "<?php\n\nnamespace $namespace;\n\nclass Mailer {}\n" );
		if ( ! \is_null( $excluded ) ) {
			self::extend_config( $project, "\$config['exclude-namespaces'][] = " . \var_export( $excluded, true ) . ';' );
		}

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringContainsString( 'outside the prefix', $exception->getMessage() );
			self::assertMatchesRegularExpression( '/\n' . \preg_quote( $namespace, '/' ) . '$/m', $exception->getMessage() );
		}
	}

	public function test_a_polyfill_of_a_php_class_passes_the_check(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		\file_put_contents( $project . '/vendor/acme/commerce/lib/Polyfill.php', "<?php\n\nif ( \\PHP_VERSION_ID < 80000 ) {\n\tclass Stringable {}\n}\n" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\\class_alias('Acme\\Scoped\\Stringable', 'Stringable', \\false);", self::read( $project . '/vendor-prefixed/acme/commerce/lib/Polyfill.php' ) );
	}

	public function test_scope_run_passes_a_nowdoc_php_scoper_leaves_unscoped(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, "\$template = <<<'PHP'\n\n<?php namespace Generated; class Example {}\nPHP;" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( "\n<?php namespace Generated; class Example {}\n", self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public function test_scope_run_passes_a_nowdoc_that_does_not_parse_as_php(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		self::add_to_section( $project, "\$template = <<<'PHP'\n<?php return %s;\nPHP;" );

		ScopePhpDependencies::scope( $project );

		self::assertStringContainsString( '<?php return %s;', self::read( $project . '/vendor-prefixed' . self::SECTION ) );
	}

	public function test_scope_run_names_a_scoped_file_it_cannot_parse(): void {
		$project = self::make_project( array( 'acme/commerce' ) );
		\file_put_contents( $project . '/vendor/acme/commerce/lib/Broken.php', "<?php\n\nclass {\n" );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( '#acme/commerce/lib/Broken\.php#' );

		ScopePhpDependencies::scope( $project );
	}

	public function test_scope_run_names_a_stubs_file_it_cannot_parse(): void {
		$project = self::make_project( array( 'acme/commerce' ), array( 'scoping-stubs' => array( './stubs/host-plugin.php', './stubs/broken.php' ) ) );
		\file_put_contents( $project . '/stubs/broken.php', "<?php\n\nfunction {\n" );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( "#Could not parse '[^']*/stubs/broken\.php'#" );

		ScopePhpDependencies::scope( $project );
	}

	public function test_scope_run_fails_when_a_recipe_target_is_missing(): void {
		$project = self::make_project( array( 'php-di/php-di' ) );
		\unlink( $project . '/vendor/php-di/php-di/src/Compiler/Template.php' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( 'src/Compiler/Template.php' );

		ScopePhpDependencies::scope( $project );
	}

	public function test_scope_run_fails_when_a_recipe_s_search_string_is_gone(): void {
		$project = self::make_project( array( 'dompdf/php-font-lib' ), array(), array( 'dompdf/php-font-lib' ) );
		$file    = $project . '/vendor/dompdf/php-font-lib/src/FontLib/TrueType/File.php';
		\file_put_contents( $file, \str_replace( 'return $class_parts[1];', 'return \end( $class_parts );', self::read( $file ) ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( '/no longer contains/' );

		ScopePhpDependencies::scope( $project );
	}

	public function test_scope_run_fails_before_php_scoper_without_a_scoping_prefix(): void {
		$project = self::make_project( array( 'acme/loader' ), array( 'scoping-prefix' => null ) );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringContainsString( 'extra.scoping-prefix', $exception->getMessage() );
		}

		self::assertDirectoryDoesNotExist( $project . '/vendor-prefixed' );
	}

	public function test_scope_run_fails_without_the_project_directory(): void {
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( 'does not exist' );

		ScopePhpDependencies::scope( self::FIXTURE_DIR . '/absent' );
	}

	#[DataProvider( 'provide_missing_packages' )]
	public function test_scope_run_fails_when_a_package_to_scope_is_missing( array $names, array $installed, string $message ): void {
		$project = self::make_project( $names, array(), $installed );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( $message );

		ScopePhpDependencies::scope( $project );
	}

	public static function provide_missing_packages(): array {
		$without_psr_log = \array_values( \array_diff( \array_merge( self::FIXTURE_PACKAGES, self::THIRD_PARTY_PACKAGES ), array( 'psr/log' ) ) );
		return array(
			'named-package'       => array( array( 'acme/absent' ), self::FIXTURE_PACKAGES, 'acme/absent' ),
			'pattern'             => array( array( 'acme/absent-*' ), self::FIXTURE_PACKAGES, 'acme/absent-*' ),
			'required-dependency' => array( array( 'acme/commerce' ), $without_psr_log, 'psr/log' ),
			'no-package'          => array( array(), self::FIXTURE_PACKAGES, 'Name at least one package' ),
		);
	}

	public function test_scope_run_reads_packages_from_the_composer_vendor_directory(): void {
		$project = self::make_project( array( 'acme/legacy' ), array(), self::FIXTURE_PACKAGES, 'lib/vendor' );

		ScopePhpDependencies::scope( $project );

		self::assertSame( array( 'acme/legacy' ), self::package_dirs( $project . '/vendor-prefixed' ) );
	}

	public function test_scope_run_refuses_an_output_directory_that_resolves_elsewhere(): void {
		$project = self::make_project( array( 'acme/loader' ) );
		\mkdir( $project . '/src' );
		\file_put_contents( $project . '/src/Plugin.php', "<?php\n" );
		\symlink( $project . '/src', $project . '/vendor-prefixed' );

		try {
			ScopePhpDependencies::scope( $project );
			self::fail( 'The scope run did not fail.' );
		} catch ( \RuntimeException $exception ) {
			self::assertStringContainsString( 'which is a symbolic link', $exception->getMessage() );
		}

		self::assertFileExists( $project . '/src/Plugin.php' );
	}

	public function test_scope_run_writes_only_to_vendor_prefixed_whatever_the_config_says(): void {
		$project = self::make_project( array( 'acme/loader' ) );
		\mkdir( $project . '/src' );
		\file_put_contents( $project . '/src/Plugin.php', "<?php\n" );
		self::extend_config( $project, "\$config['output-dir'] = __DIR__ . '/src';" );

		ScopePhpDependencies::scope( $project );

		self::assertFileExists( $project . '/src/Plugin.php' );
		self::assertSame( array( 'acme/loader' ), self::package_dirs( $project . '/vendor-prefixed' ) );
	}

	public function test_scope_run_refuses_a_symlinked_package(): void {
		$project = self::make_project( array( 'acme/loader' ) );
		new Filesystem()->remove( $project . '/vendor/acme/loader' );
		\symlink( self::FIXTURE_DIR . '/packages/loader', $project . '/vendor/acme/loader' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( 'symbolic link' );

		ScopePhpDependencies::scope( $project );
	}

	#[Group( 'slow' )]
	public function test_dompdf_renders_through_its_recipes(): void {
		$project = self::make_project( array( 'dompdf/dompdf' ), array(), array( 'dompdf/dompdf', 'dompdf/php-font-lib', 'dompdf/php-svg-lib', 'masterminds/html5', 'sabberworm/php-css-parser' ) );
		ScopePhpDependencies::scope( $project );
		$render = <<<'PHP'
			<?php
			require %s;
			require __DIR__ . '/vendor-prefixed/scoper-autoload.php';
			$dompdf = new \Acme\Scoped\Dompdf\Dompdf( array( 'tempDir' => sys_get_temp_dir() ) );
			$dompdf->loadHtml( '<html><body><h1 style="font-family: DejaVu Sans">Quote #42</h1><p>Žluťoučký kůň</p><svg width="10" height="10"><rect width="10" height="10"/></svg></body></html>' );
			$dompdf->setPaper( 'A4' );
			$dompdf->render();
			echo substr( (string) $dompdf->output(), 0, 5 ), class_exists( 'Dompdf\Dompdf', false ) ? ' and the unprefixed Dompdf loaded' : '';
			PHP;
		\file_put_contents( $project . '/render.php', \sprintf( $render, \var_export( self::VENDOR_DIR . '/composer/ClassLoader.php', true ) ) );

		\exec( \escapeshellarg( \PHP_BINARY ) . ' ' . \escapeshellarg( $project . '/render.php' ) . ' 2>&1', $output, $exit_code );

		self::assertSame( 0, $exit_code, \implode( "\n", $output ) );
		self::assertSame( '%PDF-', \implode( "\n", $output ) );
	}

	protected static function scoped_project(): string {
		if ( \is_null( self::$scoped_project ) ) {
			$project = self::make_project();
			ScopePhpDependencies::scope( $project );
			self::$scoped_project = $project;
		}

		return self::$scoped_project;
	}

	protected static function make_project( array $names = array( 'acme/commerce', 'acme/legacy' ), array $extra = array(), ?array $installed = null, string $vendor = 'vendor' ): string {
		$project          = ( \realpath( \sys_get_temp_dir() ) ?: \sys_get_temp_dir() ) . '/wp-configs scoping+ ' . \bin2hex( \random_bytes( 8 ) );
		self::$projects[] = $project;
		\mkdir( $project . '/' . $vendor . '/composer', 0777, true );
		new Filesystem()->mirror( self::FIXTURE_DIR . '/stubs', $project . '/stubs' );

		$arguments = \implode( '', \array_map( static fn ( string $name ): string => ', ' . \var_export( $name, true ), $names ) );
		\file_put_contents( $project . '/scoper.inc.php', \str_replace( "( __DIR__, 'acme/commerce', 'acme/legacy' )", "( __DIR__$arguments )", self::read( self::FIXTURE_DIR . '/scoper.inc.php' ) ) );

		$manifest = self::decode( self::FIXTURE_DIR . '/composer.json' );
		self::assertIsArray( $manifest['extra'] );
		$manifest['extra'] = \array_filter( \array_merge( $manifest['extra'], $extra ), static fn ( mixed $value ): bool => ! \is_null( $value ) );
		if ( 'vendor' !== $vendor ) {
			$manifest['config'] = array( 'vendor-dir' => $vendor );
		}

		\file_put_contents( $project . '/composer.json', \json_encode( $manifest, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES ) );

		$locked   = array();
		$lockfile = self::decode( self::VENDOR_DIR . '/composer/installed.json' );
		self::assertIsArray( $lockfile['packages'] );
		foreach ( $lockfile['packages'] as $package ) {
			self::assertIsArray( $package );
			self::assertIsString( $package['name'] );
			$locked[ $package['name'] ] = $package;
		}

		$packages = array();
		foreach ( $installed ?? \array_merge( self::FIXTURE_PACKAGES, self::THIRD_PARTY_PACKAGES ) as $name ) {
			if ( \str_starts_with( $name, 'acme/' ) ) {
				$source  = self::FIXTURE_DIR . '/packages/' . \substr( $name, 5 );
				$package = self::decode( $source . '/composer.json' ) + array(
					'version' => '1.0.0',
					'type'    => 'library',
				);
			} else {
				$source  = self::VENDOR_DIR . '/' . $name;
				$package = $locked[ $name ];
			}

			new Filesystem()->mirror( $source, $project . '/' . $vendor . '/' . $name );
			$packages[] = array( 'install-path' => '../' . $name ) + $package;
		}

		self::record_installed_packages( $project . '/' . $vendor, $manifest, $packages );
		return $project;
	}

	protected static function add_to_section( string $project, string $code, string $before = self::SECTION_RETURN ): void {
		$section = $project . '/vendor' . self::SECTION;
		$edited  = \str_replace( $before, "$code\n$before", self::read( $section ), $count );
		self::assertSame( 1, $count );
		\file_put_contents( $section, $edited );
	}

	protected static function extend_config( string $project, string $code ): void {
		$edited = \str_replace( 'return ( require', '$config = ( require', self::read( $project . '/scoper.inc.php' ), $count );
		self::assertSame( 1, $count );
		\file_put_contents( $project . '/scoper.inc.php', "$edited$code\nreturn \$config;\n" );
	}

	protected static function package_dirs( string $output_dir ): array {
		$package_dirs = \glob( $output_dir . '/*/*', \GLOB_ONLYDIR );
		self::assertIsArray( $package_dirs );

		return \array_map( static fn ( string $dir ): string => \substr( $dir, \strlen( $output_dir ) + 1 ), $package_dirs );
	}

	protected static function entries( string $dir ): array {
		$entries = \scandir( $dir );
		self::assertIsArray( $entries );

		return \array_values( \array_diff( $entries, array( '.', '..' ) ) );
	}

	protected static function decode( string $file ): array {
		$decoded = \json_decode( self::read( $file ), true, flags: \JSON_THROW_ON_ERROR );
		self::assertIsArray( $decoded );

		return $decoded;
	}

	protected static function read( string $file ): string {
		$contents = \file_get_contents( $file );
		self::assertIsString( $contents );

		return $contents;
	}
}
