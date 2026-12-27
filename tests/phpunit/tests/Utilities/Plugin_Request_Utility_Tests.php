<?php
/**
 * Tests for the Plugin_Request_Utility class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\AJAX_Runner;
use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks;
use WordPress\Plugin_Check\Checker\Checks\General\I18n_Usage_Check;
use WordPress\Plugin_Check\Checker\CLI_Runner;
use WordPress\Plugin_Check\Checker\Runtime_Environment_Setup;
use WordPress\Plugin_Check\Test_Data\Runtime_Check;
use WordPress\Plugin_Check\Test_Utils\Traits\With_Mock_Filesystem;
use WordPress\Plugin_Check\Utilities\Ignore_Matcher;
use WordPress\Plugin_Check\Utilities\PCP_Ignore_Utility;
use WordPress\Plugin_Check\Utilities\Plugin_Request_Utility;

class Plugin_Request_Utility_Tests extends WP_UnitTestCase {

	use With_Mock_Filesystem;

	/**
	 * Storage for preparation cleanups that need to be run after a test.
	 *
	 * @var array
	 */
	private $cleanups = array();

	public function tear_down() {
		if ( count( $this->cleanups ) > 0 ) {
			$this->cleanups = array_reverse( $this->cleanups );
			foreach ( $this->cleanups as $cleanup ) {
				$cleanup();
			}
			$this->cleanups = array();
		}
		parent::tear_down();
	}

	public function test_get_plugin_basename_from_input() {
		$plugin = Plugin_Request_Utility::get_plugin_basename_from_input( 'plugin-check' );

		$this->assertSame( plugin_basename( WP_PLUGIN_CHECK_MAIN_FILE ), $plugin );
	}

	public function test_get_plugin_basename_from_input_with_empty_input() {
		$this->expectException( 'Exception' );
		$this->expectExceptionMessage( 'Invalid plugin slug: Plugin slug must not be empty.' );

		Plugin_Request_Utility::get_plugin_basename_from_input( '' );
	}

	public function test_get_plugin_basename_from_input_with_invalid_input() {
		$this->expectException( 'Exception' );
		$this->expectExceptionMessage( 'Invalid plugin slug: Plugin with slug invalid is not installed.' );

		Plugin_Request_Utility::get_plugin_basename_from_input( 'invalid' );
	}

	public function test_get_slug_from_url() {
		$slug = Plugin_Request_Utility::get_slug_from_url( 'http://example.com/wp-content/plugins/plugin-check/' );

		$this->assertSame( 'plugin-check', $slug );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_initialize_runner_with_cli() {
		define( 'WP_CLI', true );

		$_SERVER['argv'] = array(
			'wp',
			'plugin',
			'check',
			'plugin-check',
		);

		Plugin_Request_Utility::initialize_runner();
		$this->cleanups[] = function () {
			Plugin_Request_Utility::destroy_runner();
		};

		do_action( 'muplugins_loaded' );

		$runner = Plugin_Request_Utility::get_runner();

		unset( $_SERVER['argv'] );

		$this->assertInstanceOf( CLI_Runner::class, $runner );
	}

	public function test_initialize_runner_with_ajax() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';

		/*
		 * The runtime environment must be prepared manually before regular runtime preparations.
		 * This is necessary because in reality it happens in a separate AJAX request before.
		 */
		$runtime = new Runtime_Environment_Setup();
		$runtime->set_up();
		$this->cleanups[] = function () use ( $runtime ) {
			$runtime->clean_up();
		};

		Plugin_Request_Utility::initialize_runner();
		$this->cleanups[] = function () {
			Plugin_Request_Utility::destroy_runner();
		};

		do_action( 'muplugins_loaded' );

		$runner = Plugin_Request_Utility::get_runner();

		$this->assertInstanceOf( AJAX_Runner::class, $runner );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_destroy_runner_with_cli() {
		define( 'WP_CLI', true );

		global $wp_actions;

		$this->set_up_mock_filesystem();

		$_SERVER['argv'] = array(
			'wp',
			'plugin',
			'check',
			'plugin-check',
			'--checks=runtime_check',
		);

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'runtime_check' => new Runtime_Check(),
				);
			}
		);

		$muplugins_loaded = $wp_actions['muplugins_loaded'];
		unset( $wp_actions['muplugins_loaded'] );

		Plugin_Request_Utility::initialize_runner();
		$this->cleanups[] = function () {
			Plugin_Request_Utility::destroy_runner();
		};

		do_action( 'muplugins_loaded' );

		// Determine if one of the Universal_Runtime_Preparation was run.
		$prepared = has_filter( 'option_active_plugins' );

		Plugin_Request_Utility::destroy_runner();

		// Determine if the cleanup function was run.
		$cleanup = ! has_filter( 'option_active_plugins' );
		$runner  = Plugin_Request_Utility::get_runner();

		unset( $_SERVER['argv'] );
		$wp_actions['muplugins_loaded'] = $muplugins_loaded;

		$this->assertTrue( $prepared );
		$this->assertTrue( $cleanup );
		$this->assertNull( $runner );
	}

	public function test_destroy_runner_with_ajax() {
		global $wp_actions;

		$this->set_up_mock_filesystem();

		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'runtime_check' );

		/*
		 * The runtime environment must be prepared manually before regular runtime preparations.
		 * This is necessary because in reality it happens in a separate AJAX request before.
		 */
		$runtime = new Runtime_Environment_Setup();
		$runtime->set_up();
		$this->cleanups[] = function () use ( $runtime ) {
			$runtime->clean_up();
		};

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'runtime_check' => new Runtime_Check(),
				);
			}
		);

		$muplugins_loaded = $wp_actions['muplugins_loaded'];
		unset( $wp_actions['muplugins_loaded'] );

		Plugin_Request_Utility::initialize_runner();
		$this->cleanups[] = function () {
			Plugin_Request_Utility::destroy_runner();
		};

		do_action( 'muplugins_loaded' );

		// Determine if one of the Universal_Runtime_Preparation was run.
		$prepared = has_filter( 'option_active_plugins' );

		Plugin_Request_Utility::destroy_runner();

		// Determine if the cleanup function was run.
		$cleanup = ! has_filter( 'option_active_plugins' );
		$runner  = Plugin_Request_Utility::get_runner();

		$wp_actions['muplugins_loaded'] = $muplugins_loaded;

		$this->assertTrue( $prepared );
		$this->assertTrue( $cleanup );
		$this->assertNull( $runner );
	}

	public function test_destroy_runner_with_no_runner() {
		Plugin_Request_Utility::destroy_runner();
		$runner = Plugin_Request_Utility::get_runner();

		$this->assertNull( $runner );
	}

	public function test_default_ignore_directories() {
		$expected_directories = array(
			'.git',
			'vendor',
			'node_modules',
			'vendor_prefixed',
			'vendor-prefixed',
		);

		$actual_directories = Plugin_Request_Utility::get_directories_to_ignore();

		$this->assertEquals( $expected_directories, $actual_directories );
	}

	public function test_filter_ignore_directories() {
		// Define custom directories to ignore for testing.
		$custom_ignore_directories = array(
			'custom_directory_1',
			'custom_directory_2',
		);

		// Create a mock filter that will return our custom directories to ignore.
		$filter_name = 'wp_plugin_check_ignore_directories';
		add_filter(
			$filter_name,
			static function () use ( $custom_ignore_directories ) {
				return $custom_ignore_directories;
			}
		);

		$result = Plugin_Request_Utility::get_directories_to_ignore();

		// Remove the filter to avoid interfering with other tests.
		remove_filter(
			$filter_name,
			static function () use ( $custom_ignore_directories ) {
				return $custom_ignore_directories;
			}
		);

		$this->assertEquals( $custom_ignore_directories, $result );
	}

	public function test_ignore_directories_trailing_slashes_are_removed() {
		$callback = static function () {
			return array( 'build/', '/dist/', 'src//', 'plain', '/' );
		};
		add_filter( 'wp_plugin_check_ignore_directories', $callback );

		$result = Plugin_Request_Utility::get_directories_to_ignore();

		remove_filter( 'wp_plugin_check_ignore_directories', $callback );

		$this->assertSame( array( 'build', '/dist', 'src', 'plain', '' ), $result );
		$this->assertTrue( Ignore_Matcher::is_file_in_ignored_directory( '/var/www/plugin/build/app.js', '/var/www/plugin', $result ) );
		$this->assertTrue( Ignore_Matcher::is_file_in_ignored_directory( '/var/www/plugin/dist/app.js', '/var/www/plugin', $result ) );

		// Removing the trailing slash must not loosen the matching: a name matches whole directories only, and an anchored entry matches at the plugin root only.
		$this->assertFalse( Ignore_Matcher::is_file_in_ignored_directory( '/var/www/plugin/rebuild/app.js', '/var/www/plugin', $result ) );
		$this->assertFalse( Ignore_Matcher::is_file_in_ignored_directory( '/var/www/plugin/nested/dist/app.js', '/var/www/plugin', $result ) );
	}

	public function test_filter_ignore_files() {
		// Define custom files to ignore for testing.
		$custom_ignore_files = array(
			'file-1.php',
			'inc/file-2.php',
		);

		// Create a mock filter that will return our custom files to ignore.
		$filter_name = 'wp_plugin_check_ignore_files';
		add_filter(
			$filter_name,
			static function () use ( $custom_ignore_files ) {
				return $custom_ignore_files;
			}
		);

		$result = Plugin_Request_Utility::get_files_to_ignore();

		// Remove the filter to avoid interfering with other tests.
		remove_filter(
			$filter_name,
			static function () use ( $custom_ignore_files ) {
				return $custom_ignore_files;
			}
		);

		$this->assertEquals( $custom_ignore_files, $result );
	}

	public function test_get_pcpignore_exclusions() {
		$plugin_directory = UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore';

		$exclusions = PCP_Ignore_Utility::get_exclusions( $plugin_directory );

		$this->assertSame(
			array( '/docs', '/tests/fixtures' ),
			$exclusions['directories']
		);
		$this->assertSame(
			array( '/development-only.php', '/*.map', '/.pcpignore' ),
			$exclusions['files']
		);
		$this->assertSame( '', PCP_Ignore_Utility::get_warning() );
	}

	public function test_get_pcpignore_exclusions_without_ignore_file() {
		$plugin_directory = UNIT_TESTS_PLUGIN_DIR . 'test-plugin-ignore-files';

		$exclusions = PCP_Ignore_Utility::get_exclusions( $plugin_directory );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', PCP_Ignore_Utility::get_warning() );
	}

	public function test_get_pcpignore_exclusions_for_single_file_plugin() {
		$exclusions = PCP_Ignore_Utility::get_exclusions( WP_PLUGIN_DIR . '/foo-single.php' );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', PCP_Ignore_Utility::get_warning() );
	}

	public function test_get_pcpignore_exclusions_with_unreadable_file() {
		$plugin_directory = UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore';
		$ignore_file      = trailingslashit( $plugin_directory ) . '.pcpignore';

		$filter = static function ( $is_readable, $file ) use ( $ignore_file ) {
			return $ignore_file === $file ? false : $is_readable;
		};
		add_filter( 'wp_plugin_check_pcpignore_is_readable', $filter, 10, 2 );
		$this->cleanups[] = static function () use ( $filter ) {
			remove_filter( 'wp_plugin_check_pcpignore_is_readable', $filter );
		};

		$exclusions = PCP_Ignore_Utility::get_exclusions( $plugin_directory );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertNotSame( '', PCP_Ignore_Utility::get_warning() );
	}

	public function test_pcpignore_wildcards_do_not_cross_directory_boundaries() {
		$plugin_root = '/plugin';

		$this->assertTrue( Ignore_Matcher::is_file_ignored( '/plugin/app.js.map', $plugin_root, array( '/*.map' ) ) );
		$this->assertFalse( Ignore_Matcher::is_file_ignored( '/plugin/assets/app.js.map', $plugin_root, array( '/*.map' ) ) );
		$this->assertTrue( Ignore_Matcher::is_file_in_ignored_directory( '/plugin/docs-new/readme.txt', $plugin_root, array( '/docs*' ) ) );
		$this->assertFalse( Ignore_Matcher::is_file_in_ignored_directory( '/plugin/includes/docs-new/readme.txt', $plugin_root, array( '/docs*' ) ) );
	}

	public function test_pcpignore_php_codesniffer_patterns_match_glob_semantics() {
		$plugin_root = '/plugin';

		$this->assertSame( '^/plugin/[^/]{0,}\\.map$', Ignore_Matcher::get_php_codesniffer_file_ignore_pattern( $plugin_root, '/*.map' ) );
		$this->assertSame( '^/plugin/file[^/]\\.php$', Ignore_Matcher::get_php_codesniffer_file_ignore_pattern( $plugin_root, '/file?.php' ) );
		$this->assertSame( '^/plugin/data\\[1\\]\\.php$', Ignore_Matcher::get_php_codesniffer_file_ignore_pattern( $plugin_root, '/data[1].php' ) );
		$this->assertSame( '^/plugin/docs[^/]{0,}/*', Ignore_Matcher::get_php_codesniffer_directory_ignore_pattern( $plugin_root, '/docs*' ) );
	}

	public function test_pcpignore_directory_exclusion_is_anchored_to_plugin_root() {
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function () {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		// Without exclusions, both docs/example.php (root) and
		// includes/docs/real-code.php (nested) trigger an error.
		$check_context   = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore/load.php' );
		$results_without = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 2, $results_without->get_error_count() );

		// With .pcpignore exclusions applied, only the root-level docs/
		// directory is excluded; the nested includes/docs/ directory, which
		// merely shares the same directory name, must still be scanned.
		PCP_Ignore_Utility::apply_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore' );

		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore/load.php' );
		$results_with  = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 1, $results_with->get_error_count() );
	}

	public function test_plugin_without_error_for_ignore_directories() {

		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-ignore-directories/load.php' );
		$checks        = new Checks();
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		// Define custom directories to ignore for testing.
		$custom_ignore_directories = array( 'custom_directory' );

		// Create a mock filter that will return our custom directories to ignore.
		$filter_name = 'wp_plugin_check_ignore_directories';
		add_filter(
			$filter_name,
			static function () use ( $custom_ignore_directories ) {
				return $custom_ignore_directories;
			}
		);

		$results = $checks->run_checks( $check_context, $checks_to_run );

		// Remove the filter to avoid interfering with other tests.
		remove_filter(
			$filter_name,
			static function () use ( $custom_ignore_directories ) {
				return $custom_ignore_directories;
			}
		);

		$this->assertInstanceOf( Check_Result::class, $results );
		$this->assertEmpty( $results->get_warnings() );
		$this->assertEmpty( $results->get_errors() );
	}

	public function test_plugin_with_error_for_ignore_directories() {

		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-ignore-directories/load.php' );
		$checks        = new Checks();
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		add_filter( 'wp_plugin_check_ignore_directories', '__return_empty_array' );

		$results = $checks->run_checks( $check_context, $checks_to_run );

		$this->assertInstanceOf( Check_Result::class, $results );

		$errors = $results->get_errors();

		$this->assertNotEmpty( $errors );
		$this->assertArrayHasKey( 'custom_directory/error.php', $errors );
		$this->assertEquals( 2, $results->get_error_count() );

		// Check for WordPress.WP.I18n.MissingTranslatorsComment error on Line no 26 and column no at 5.
		$this->assertArrayHasKey( 11, $errors['custom_directory/error.php'] );
		$this->assertArrayHasKey( 6, $errors['custom_directory/error.php'][11] );
		$this->assertArrayHasKey( 'code', $errors['custom_directory/error.php'][11][6][0] );
		$this->assertEquals( 'WordPress.WP.I18n.MissingTranslatorsComment', $errors['custom_directory/error.php'][11][6][0]['code'] );

		// Check for WordPress.WP.I18n.NonSingularStringLiteralDomain error on Line no 33 and column no at 29.
		$this->assertArrayHasKey( 18, $errors['custom_directory/error.php'] );
		$this->assertArrayHasKey( 30, $errors['custom_directory/error.php'][18] );
		$this->assertArrayHasKey( 'code', $errors['custom_directory/error.php'][18][30][0] );
		$this->assertEquals( 'WordPress.WP.I18n.NonSingularStringLiteralDomain', $errors['custom_directory/error.php'][18][30][0]['code'] );
	}

	public function test_plugin_for_ignore_files_with_empty_filter() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-ignore-files/load.php' );
		$checks        = new Checks();
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		$results = $checks->run_checks( $check_context, $checks_to_run );

		$this->assertInstanceOf( Check_Result::class, $results );

		$errors = $results->get_errors();

		$this->assertNotEmpty( $errors );
		$this->assertArrayHasKey( 'bar.php', $errors );
		$this->assertArrayHasKey( 'foobar.php', $errors );
		$this->assertArrayHasKey( 'subdirectory/error.php', $errors );
		$this->assertEquals( 3, $results->get_error_count() );

		// Check for WordPress.WP.I18n.MissingTranslatorsComment error on Line no 7 and column 10.
		$this->assertArrayHasKey( 7, $errors['bar.php'] );
		$this->assertArrayHasKey( 10, $errors['bar.php'][7] );
		$this->assertArrayHasKey( 'code', $errors['bar.php'][7][10][0] );
		$this->assertEquals( 'WordPress.WP.I18n.MissingTranslatorsComment', $errors['bar.php'][7][10][0]['code'] );

		// Check for WordPress.WP.I18n.NonSingularStringLiteralText error on Line no 7 and column 13.
		$this->assertArrayHasKey( 7, $errors['foobar.php'] );
		$this->assertArrayHasKey( 13, $errors['foobar.php'][7] );
		$this->assertArrayHasKey( 'code', $errors['foobar.php'][7][13][0] );
		$this->assertEquals( 'WordPress.WP.I18n.NonSingularStringLiteralText', $errors['foobar.php'][7][13][0]['code'] );

		// Check for WordPress.WP.I18n.NonSingularStringLiteralDomain error on Line no 7 and column 29.
		$this->assertArrayHasKey( 7, $errors['subdirectory/error.php'] );
		$this->assertArrayHasKey( 29, $errors['subdirectory/error.php'][7] );
		$this->assertArrayHasKey( 'code', $errors['subdirectory/error.php'][7][29][0] );
		$this->assertEquals( 'WordPress.WP.I18n.NonSingularStringLiteralDomain', $errors['subdirectory/error.php'][7][29][0]['code'] );
	}

	public function test_plugin_for_ignore_files_with_custom_filter() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-ignore-files/load.php' );
		$checks        = new Checks();
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		$custom_ignore_files = array(
			'bar.php',
		);

		// Create a mock filter that will return our custom files to ignore.
		$filter_name = 'wp_plugin_check_ignore_files';
		add_filter(
			$filter_name,
			static function () use ( $custom_ignore_files ) {
				return $custom_ignore_files;
			}
		);

		$results = $checks->run_checks( $check_context, $checks_to_run );

		// Remove the filter to avoid interfering with other tests.
		remove_filter(
			$filter_name,
			static function () use ( $custom_ignore_files ) {
				return $custom_ignore_files;
			}
		);

		$this->assertInstanceOf( Check_Result::class, $results );

		$errors   = $results->get_errors();
		$warnings = $results->get_warnings();

		$this->assertNotEmpty( $errors );
		$this->assertEmpty( $warnings );
		$this->assertEquals( 2, $results->get_error_count() );
		$this->assertEquals( 0, $results->get_warning_count() );
	}
}
