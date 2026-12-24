<?php
/**
 * Tests for the Enqueued_Styles_Size_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Checks\Performance\Enqueued_Styles_Size_Check;
use WordPress\Plugin_Check\Checker\Preparation;
use WordPress\Plugin_Check\Test_Utils\TestCase\Runtime_Check_UnitTestCase;

class Enqueued_Styles_Size_Check_Tests extends Runtime_Check_UnitTestCase {

	public function test_get_shared_preparations() {
		$check        = new Enqueued_Styles_Size_Check();
		$preparations = $check->get_shared_preparations();

		$this->assertIsArray( $preparations );

		foreach ( $preparations as $class => $args ) {
			$instance = new $class( ...$args );
			$this->assertInstanceOf( Preparation::class, $instance );
		}
	}

	public function test_prepare() {
		// Create variables in global state.
		$_GET['test_prepare']    = true;
		$_POST['test_prepare']   = true;
		$_SERVER['test_prepare'] = true;

		$current_screen            = $GLOBALS['current_screen'];
		$GLOBALS['current_screen'] = 'test_prepare';

		$check   = new Enqueued_Styles_Size_Check();
		$cleanup = $check->prepare();

		// Modify the variables in the global state.
		$_GET['test_prepare']      = false;
		$_POST['test_prepare']     = false;
		$_SERVER['test_prepare']   = false;
		$GLOBALS['current_screen'] = 'altered';

		$cleanup();

		$test_get     = $_GET['test_prepare'];
		$test_post    = $_POST['test_prepare'];
		$test_server  = $_SERVER['test_prepare'];
		$test_globals = $GLOBALS['current_screen'];

		// Restore the global state.
		unset( $_GET['test_prepare'] );
		unset( $_POST['test_prepare'] );
		unset( $_SERVER['test_prepare'] );
		$GLOBALS['current_screen'] = $current_screen;

		$this->assertTrue( $test_get );
		$this->assertTrue( $test_post );
		$this->assertTrue( $test_server );
		$this->assertSame( 'test_prepare', $test_globals );
	}

	public function test_run_without_errors() {
		// Load the test plugin.
		require UNIT_TESTS_PLUGIN_DIR . 'test-plugin-enqueued-style-size-check/load.php';

		$check   = new Enqueued_Styles_Size_Check();
		$context = $this->get_context( WP_PLUGIN_CHECK_MAIN_FILE );
		$results = $this->run_check( $check, $context );

		$errors   = $results->get_errors();
		$warnings = $results->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertEmpty( $warnings );

		$this->assertEquals( 0, $results->get_error_count() );
		$this->assertEquals( 0, $results->get_warning_count() );
	}

	public function test_run_with_errors() {
		// Load the test plugin.
		require UNIT_TESTS_PLUGIN_DIR . 'test-plugin-enqueued-style-size-check/load.php';

		// Test with low threshold to force warnings.
		$check   = new Enqueued_Styles_Size_Check( 1 );
		$context = $this->get_context( WP_PLUGIN_CHECK_MAIN_FILE );
		$results = $this->run_check( $check, $context );

		$errors   = $results->get_errors();
		$warnings = $results->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertNotEmpty( $warnings );

		$this->assertEquals( 0, $results->get_error_count() );
		$this->assertEquals( 4, $results->get_warning_count() );
	}

	public function test_run_with_errors_for_inline_style() {
		// Load the test plugin.
		require UNIT_TESTS_PLUGIN_DIR . 'test-plugin-enqueued-style-size-check/load.php';

		// Test with threshold under the enqueued test-style.css byte size.
		$check   = new Enqueued_Styles_Size_Check( 20 );
		$context = $this->get_context( WP_PLUGIN_CHECK_MAIN_FILE );
		$results = $this->run_check( $check, $context );

		$errors   = $results->get_errors();
		$warnings = $results->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertNotEmpty( $warnings );

		$this->assertEquals( 0, $results->get_error_count() );
		$this->assertEquals( 4, $results->get_warning_count() );
	}

	public function test_run_counts_external_dependencies() {
		require UNIT_TESTS_PLUGIN_DIR . 'test-plugin-enqueued-style-size-check/load.php';

		// Above the plugin's style plus its direct dependency (1050 bytes), below the total once the
		// transitive dependency is counted (1550 bytes).
		$check   = new Enqueued_Styles_Size_Check( 1200 );
		$context = $this->get_context( WP_PLUGIN_CHECK_MAIN_FILE );
		$results = $this->run_check( $check, $context );

		$this->assertEmpty( $results->get_errors() );
		$this->assertEquals( 4, $results->get_warning_count() );

		// A 34-byte stylesheet with a 16-byte inline block, and 1500 bytes of dependencies.
		$expected_plugin_size     = 50;
		$expected_dependency_size = 1500;
		$expected_total_size      = $expected_plugin_size + $expected_dependency_size;

		$split_warning = null;
		foreach ( $this->flatten_warning_messages( $results->get_warnings() ) as $message ) {
			if ( false !== strpos( $message, 'add a further' ) ) {
				$split_warning = $message;
				break;
			}
		}

		$this->assertNotNull( $split_warning, 'A warning should break down the plugin styles and their dependencies.' );
		$this->assertStringContainsString( 'total ' . size_format( $expected_plugin_size ) . ',', $split_warning );
		$this->assertStringContainsString( 'add a further ' . size_format( $expected_dependency_size ) . ',', $split_warning );
		$this->assertStringContainsString( 'for a combined ' . size_format( $expected_total_size ) . ',', $split_warning );
	}
}
