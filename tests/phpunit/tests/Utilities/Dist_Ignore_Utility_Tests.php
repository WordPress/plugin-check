<?php
/**
 * Tests for the Dist_Ignore_Utility class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Checks;
use WordPress\Plugin_Check\Checker\Checks\General\I18n_Usage_Check;
use WordPress\Plugin_Check\Utilities\Dist_Ignore_Utility;

class Dist_Ignore_Utility_Tests extends WP_UnitTestCase {

	public function test_has_ignore_file() {
		$this->assertTrue( Dist_Ignore_Utility::has_ignore_file( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore' ) );
		$this->assertTrue( Dist_Ignore_Utility::has_ignore_file( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore/load.php' ) );
		$this->assertFalse( Dist_Ignore_Utility::has_ignore_file( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore' ) );
	}

	public function test_has_ignore_file_for_single_file_plugin() {
		$this->assertFalse( Dist_Ignore_Utility::has_ignore_file( WP_PLUGIN_DIR . '/foo-single.php' ) );
	}

	public function test_get_exclusions() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore' );

		// "/bin/" is anchored; "docs" is unanchored, so it matches at any depth.
		$this->assertSame(
			array( '/bin', '/docs', '/includes/docs' ),
			$exclusions['directories']
		);

		// "*.map" matches at any depth, "!/assets/keep.map" re-includes one,
		// and "src/**/*.scss" matches through any number of directories.
		$this->assertSame(
			array( '/.distignore', '/assets/app.js.map', '/src/styles/main.scss' ),
			$exclusions['files']
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_exclusions_without_ignore_file() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore' );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_exclusions_for_single_file_plugin() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( WP_PLUGIN_DIR . '/foo-single.php' );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_apply_exclusions_skips_distignored_files() {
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

		// Without exclusions, every PHP file with an i18n error is reported:
		// bin/build.php, docs/example.php, includes/docs/real-code.php and includes/shipped.php.
		$check_context   = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore/load.php' );
		$results_without = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 4, $results_without->get_error_count() );

		// With .distignore exclusions, only the shipped file is scanned.
		Dist_Ignore_Utility::apply_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore' );

		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore/load.php' );
		$results_with  = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 1, $results_with->get_error_count() );
		$this->assertArrayHasKey( 'includes/shipped.php', $results_with->get_errors() );
	}
}
