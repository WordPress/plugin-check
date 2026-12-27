<?php
/**
 * Tests for the Usage_Tracking_Consent_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Plugin_Repo\Usage_Tracking_Consent_Check;

class Usage_Tracking_Consent_Check_Tests extends WP_UnitTestCase {

	public function test_run_with_errors() {
		$check         = new Usage_Tracking_Consent_Check();
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-usage-tracking-consent-with-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check->run( $check_result );

		$warnings = $check_result->get_warnings();

		$this->assertSame( 0, $check_result->get_error_count() );
		$this->assertSame( 2, $check_result->get_warning_count() );
		$this->assertArrayHasKey( 'load.php', $warnings );

		$option   = $warnings['load.php'][18][16][0];
		$checkbox = $warnings['load.php'][27][1][0];

		$this->assertSame( 'PluginCheck.CodeAnalysis.UsageTrackingConsent.EnabledByDefault', $option['code'] );
		$this->assertSame( 7, $option['severity'] );
		$this->assertSame( 'PluginCheck.CodeAnalysis.UsageTrackingConsent.PrecheckedCheckbox', $checkbox['code'] );
		$this->assertSame( 7, $checkbox['severity'] );
	}

	public function test_run_without_errors() {
		$check         = new Usage_Tracking_Consent_Check();
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-usage-tracking-consent-without-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check->run( $check_result );

		$this->assertSame( 0, $check_result->get_error_count() );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}
}
