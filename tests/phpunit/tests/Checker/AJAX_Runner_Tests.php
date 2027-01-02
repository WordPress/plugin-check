<?php
/**
 * Tests for the Checks class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\AJAX_Runner;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Exception\Invalid_Check_Slug_Exception;
use WordPress\Plugin_Check\Checker\Runtime_Environment_Setup;
use WordPress\Plugin_Check\Test_Data\Empty_Check;
use WordPress\Plugin_Check\Test_Data\Error_Check;
use WordPress\Plugin_Check\Test_Data\Runtime_Check;
use WordPress\Plugin_Check\Test_Utils\Traits\With_Mock_Filesystem;

class AJAX_Runner_Tests extends WP_UnitTestCase {

	use With_Mock_Filesystem;

	/**
	 * Storage for preparation cleanups that need to be run after a test.
	 *
	 * @var array
	 */
	private $cleanups = array();

	public function set_up() {
		parent::set_up();

		// Setup the mock filesystem so the Runtime_Environment_Setup works correctly within the AJAX_Runner.
		$this->set_up_mock_filesystem();
	}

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

	public function test_is_plugin_check_returns_true() {
		// Mock the AJAX request.
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';

		$runner = new AJAX_Runner();

		$this->assertTrue( $runner->is_plugin_check() );
	}

	public function test_is_plugin_check_returns_false() {
		// Mock the AJAX request.
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'a_different_ajax_request';

		$runner = new AJAX_Runner();

		$this->assertFalse( $runner->is_plugin_check() );
	}

	public function test_is_plugin_check_returns_false_not_ajax() {
		// Mock the AJAX request.
		add_filter( 'wp_doing_ajax', '__return_false' );

		$runner = new AJAX_Runner();

		$this->assertFalse( $runner->is_plugin_check() );
	}

	public function test_prepare_with_runtime_check() {
		global $wp_actions;

		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'runtime_check' );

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

		/*
		 * The runtime environment must be prepared manually before regular runtime preparations.
		 * This is necessary because in reality it happens in a separate AJAX request before.
		 */
		$runtime = new Runtime_Environment_Setup();
		$runtime->set_up();
		$this->cleanups[] = function () use ( $runtime ) {
			$runtime->clean_up();
		};

		$runner           = new AJAX_Runner();
		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$wp_actions['muplugins_loaded'] = $muplugins_loaded;

		$this->assertIsCallable( $cleanup );

		// Assert the Universal_Runtime_Preparation was run.
		$this->assertTrue( has_filter( 'option_active_plugins' ) );
		$this->assertTrue( has_filter( 'default_option_active_plugins' ) );
		$this->assertTrue( has_filter( 'stylesheet' ) );
		$this->assertTrue( has_filter( 'template' ) );
		$this->assertTrue( has_filter( 'pre_option_template' ) );
		$this->assertTrue( has_filter( 'pre_option_stylesheet' ) );
		$this->assertTrue( has_filter( 'pre_option_current_theme' ) );
		$this->assertTrue( has_filter( 'pre_option_template_root' ) );
		$this->assertTrue( has_filter( 'pre_option_stylesheet_root' ) );
	}

	public function test_prepare_with_static_check() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'empty_check' );

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'empty_check' => new Empty_Check(),
				);
			}
		);

		$runner           = new AJAX_Runner();
		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$this->assertIsCallable( $cleanup );

		// Assert the Universal_Runtime_Preparation was not run.
		$this->assertFalse( has_filter( 'option_active_plugins' ) );
		$this->assertFalse( has_filter( 'default_option_active_plugins' ) );
		$this->assertFalse( has_filter( 'stylesheet' ) );
		$this->assertFalse( has_filter( 'template' ) );
		$this->assertFalse( has_filter( 'pre_option_template' ) );
		$this->assertFalse( has_filter( 'pre_option_stylesheet' ) );
		$this->assertFalse( has_filter( 'pre_option_current_theme' ) );
		$this->assertFalse( has_filter( 'pre_option_template_root' ) );
		$this->assertFalse( has_filter( 'pre_option_stylesheet_root' ) );
	}

	public function test_run() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'empty_check' );

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'empty_check' => new WordPress\Plugin_Check\Test_Data\Empty_Check(),
				);
			}
		);

		$runner           = new AJAX_Runner();
		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$results = $runner->run();

		$this->assertInstanceOf( Check_Result::class, $results );
		$this->assertEmpty( $results->get_warnings() );
		$this->assertEmpty( $results->get_errors() );
	}

	public function test_run_with_errors() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'error_check' );

		add_filter(
			'wp_plugin_check_checks',
			function ( $checks ) {
				return array(
					'error_check' => new Error_Check(),
				);
			}
		);

		$runner           = new AJAX_Runner();
		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$results = $runner->run();

		$this->assertInstanceOf( Check_Result::class, $results );
		$this->assertEmpty( $results->get_warnings() );
		$this->assertNotEmpty( $results->get_errors() );
	}

	public function test_runner_initialized_early_throws_plugin_basename_exception() {
		global $wp_actions;

		$this->expectException( 'Exception' );
		$this->expectExceptionMessage( 'Invalid plugin: The plugin set does not match the original request parameter.' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'empty_check' );

		$muplugins_loaded = $wp_actions['muplugins_loaded'];
		unset( $wp_actions['muplugins_loaded'] );

		$runner = new AJAX_Runner();

		$wp_actions['muplugins_loaded'] = $muplugins_loaded;

		$runner->set_plugin( 'invalid-plugin' );

		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$runner->run();
	}

	public function test_runner_initialized_early_throws_checks_exception() {
		global $wp_actions;

		$this->expectException( 'Exception' );
		$this->expectExceptionMessage( 'Invalid checks: The checks to run do not match the original request.' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'plugin_check_run_checks';
		$_REQUEST['plugin'] = 'plugin-check';
		$_REQUEST['checks'] = array( 'empty_check' );

		$muplugins_loaded = $wp_actions['muplugins_loaded'];
		unset( $wp_actions['muplugins_loaded'] );

		$runner = new AJAX_Runner();

		$wp_actions['muplugins_loaded'] = $muplugins_loaded;

		$runner->set_check_slugs( array( 'runtime_check' ) );

		$cleanup          = $runner->prepare();
		$this->cleanups[] = $cleanup;

		$runner->run();
	}

	public function test_runtime_notice_for_inactive_plugin_and_reset() {
		add_filter( 'pre_option_active_plugins', '__return_empty_array' );
		add_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );

		try {
			$runner = new AJAX_Runner();
			$runner->set_plugin( plugin_basename( TESTS_PLUGIN_DIR . '/plugin.php' ) );
			$runner->set_check_slugs( array() );
			$runner->set_check_exclude_slugs( array() );
			$runner->set_experimental_flag( false );
			$runner->set_categories( array( 'performance' ) );

			$runtime_checks_notice = '';
			$checks                = $runner->get_checks_to_run( $runtime_checks_notice );
			$this->assertArrayNotHasKey( 'enqueued_scripts_size', $checks );
			$this->assertArrayHasKey( 'enqueued_resources', $checks );
			$this->assertStringContainsString( 'inactive', $runtime_checks_notice );

			$runner->set_categories( array( 'security' ) );

			$checks = $runner->get_checks_to_run( $runtime_checks_notice );
			$this->assertArrayHasKey( 'late_escaping', $checks );
			$this->assertSame( '', $runtime_checks_notice );
		} finally {
			remove_filter( 'pre_option_active_plugins', '__return_empty_array' );
			remove_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );
		}
	}

	public function test_runtime_notice_for_explicit_unavailable_check() {
		add_filter( 'pre_option_active_plugins', '__return_empty_array' );
		add_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );

		try {
			$runner = new AJAX_Runner();
			$runner->set_plugin( plugin_basename( TESTS_PLUGIN_DIR . '/plugin.php' ) );
			$runner->set_check_slugs( array( 'enqueued_scripts_size' ) );
			$runner->set_check_exclude_slugs( array() );
			$runner->set_experimental_flag( false );
			$runner->set_categories( array() );

			$this->expectException( Invalid_Check_Slug_Exception::class );
			$this->expectExceptionMessage( 'inactive' );
			$runner->get_checks_to_run();
		} finally {
			remove_filter( 'pre_option_active_plugins', '__return_empty_array' );
			remove_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );
		}
	}

	public function test_runtime_notice_respects_excluded_checks() {
		$filter = static function () {
			return array(
				'empty_check'   => new Empty_Check(),
				'runtime_check' => new Runtime_Check(),
			);
		};

		add_filter( 'wp_plugin_check_checks', $filter );
		add_filter( 'pre_option_active_plugins', '__return_empty_array' );
		add_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );

		try {
			$runner = new AJAX_Runner();
			$runner->set_plugin( plugin_basename( TESTS_PLUGIN_DIR . '/plugin.php' ) );
			$runner->set_check_slugs( array() );
			$runner->set_experimental_flag( false );
			$runner->set_categories( array( 'general' ) );

			$runner->set_check_exclude_slugs( array() );
			$runtime_checks_notice = '';
			$this->assertSame( array( 'empty_check' ), array_keys( $runner->get_checks_to_run( $runtime_checks_notice ) ) );
			$this->assertStringContainsString( 'inactive', $runtime_checks_notice );

			$runner->set_check_exclude_slugs( array( 'runtime_check' ) );
			$this->assertSame( array( 'empty_check' ), array_keys( $runner->get_checks_to_run( $runtime_checks_notice ) ) );
			$this->assertSame( '', $runtime_checks_notice );
		} finally {
			remove_filter( 'wp_plugin_check_checks', $filter );
			remove_filter( 'pre_option_active_plugins', '__return_empty_array' );
			remove_filter( 'pre_site_option_active_sitewide_plugins', '__return_empty_array' );
		}
	}
}
