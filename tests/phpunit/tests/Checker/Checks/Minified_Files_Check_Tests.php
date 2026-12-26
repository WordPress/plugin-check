<?php
/**
 * Tests for the Minified_Files_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Plugin_Repo\Minified_Files_Check;

class Minified_Files_Check_Tests extends WP_UnitTestCase {

	public function test_run_with_minified_file_errors() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-minified-files-with-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Minified_Files_Check();
		$check->run( $check_result );

		$errors = $check_result->get_errors();

		$this->assertSame( array( 'minified.php' ), array_keys( $errors ) );
		$this->assertSame( 1, $check_result->get_error_count() );
		$this->assertCount( 1, wp_list_filter( reset( $errors['minified.php'][1] ), array( 'code' => 'PluginCheck.CodeAnalysis.MinifiedFile.Found' ) ) );
	}

	public function test_run_without_minified_file_errors() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-minified-files-without-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Minified_Files_Check();
		$check->run( $check_result );

		$this->assertEmpty( $check_result->get_errors() );
		$this->assertEmpty( $check_result->get_warnings() );
	}

	public function test_check_categories() {
		$check = new Minified_Files_Check();
		$this->assertNotEmpty( $check->get_categories() );
	}

	public function test_check_description() {
		$check = new Minified_Files_Check();
		$this->assertNotEmpty( $check->get_description() );
	}

	public function test_check_documentation_url() {
		$check = new Minified_Files_Check();
		$this->assertNotEmpty( $check->get_documentation_url() );
	}
}
