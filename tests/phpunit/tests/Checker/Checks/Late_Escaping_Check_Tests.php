<?php
/**
 * Tests for the Late_Escaping_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Security\Late_Escaping_Check;

class Late_Escaping_Check_Tests extends WP_UnitTestCase {

	public function test_run_with_errors() {
		$late_escape_check = new Late_Escaping_Check();
		$check_context     = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-late-escaping-errors/load.php' );
		$check_result      = new Check_Result( $check_context );

		$late_escape_check->run( $check_result );

		$errors = $check_result->get_errors();

		$this->assertNotEmpty( $errors );
		$this->assertArrayHasKey( 'load.php', $errors );
		$this->assertEquals( 1, $check_result->get_error_count() );

		// Check for WordPress.Security.EscapeOutput error on Line no 24 and column no at 6.
		$this->assertArrayHasKey( 24, $errors['load.php'] );
		$this->assertArrayHasKey( 6, $errors['load.php'][24] );
		$this->assertArrayHasKey( 'code', $errors['load.php'][24][6][0] );
		$this->assertEquals( 'WordPress.Security.EscapeOutput.OutputNotEscaped', $errors['load.php'][24][6][0]['code'] );
	}

	public function test_run_without_errors() {
		$late_escape_check = new Late_Escaping_Check();
		$check_context     = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-late-escaping-without-errors/load.php' );
		$check_result      = new Check_Result( $check_context );

		$late_escape_check->run( $check_result );

		$errors   = $check_result->get_errors();
		$warnings = $check_result->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertEmpty( $warnings );
		$this->assertEquals( 0, $check_result->get_error_count() );
		$this->assertEquals( 0, $check_result->get_warning_count() );
	}

	public function test_run_with_invalid_utf8_reports_all_errors() {
		$late_escape_check = new Late_Escaping_Check();
		$check_context     = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-late-escaping-invalid-utf8/load.php' );
		$check_result      = new Check_Result( $check_context );

		$late_escape_check->run( $check_result );

		$errors = $check_result->get_errors();

		// The file with the invalid byte and the unrelated file must both be reported completely.
		$this->assertSame( 4, $check_result->get_error_count() );
		$this->assertArrayHasKey( 'other.php', $errors );
		$this->assertSame( 'WordPress.Security.EscapeOutput.OutputNotEscaped', $errors['other.php'][8][6][0]['code'] );
		$this->assertArrayHasKey( 'load.php', $errors );
		$this->assertSame( array( 18, 21, 23 ), array_keys( $errors['load.php'] ) );

		// The invalid byte is replaced, so the message can still be displayed.
		$this->assertStringContainsString( "\u{FFFD} \$test_plugin_name", $errors['load.php'][21][6][0]['message'] );
	}
}
