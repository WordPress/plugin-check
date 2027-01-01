<?php
/**
 * Tests for referencing the Plugin Check sniffs by file path.
 *
 * @package plugin-check
 */

class Sniffs_By_Path_Tests extends WP_UnitTestCase {

	public function test_sniffs_load_without_being_in_installed_paths() {
		$vendor_dir = WP_PLUGIN_CHECK_PLUGIN_DIR_PATH . 'vendor/';

		// Leave out the Plugin Check sniffs, since external projects do not have them registered.
		$installed_paths = array(
			$vendor_dir . 'phpcsstandards/phpcsextra',
			$vendor_dir . 'phpcsstandards/phpcsutils',
			$vendor_dir . 'wp-coding-standards/wpcs',
		);

		$command = array(
			PHP_BINARY,
			$vendor_dir . 'squizlabs/php_codesniffer/bin/phpcs',
			'-q',
			'--no-cache',
			'--report=json',
			'--runtime-set',
			'installed_paths',
			implode( ',', $installed_paths ),
			'--standard=' . UNIT_TESTS_PLUGIN_DIR . '../rulesets/sniffs-by-path.xml',
			UNIT_TESTS_PLUGIN_DIR . 'test-plugin-review-phpcs-errors/load.php',
		);

		// A separate process is needed, as the sniff classes may already be loaded in this one.
		exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $output );

		$output = implode( "\n", $output );
		$report = json_decode( $output, true );

		$this->assertIsArray( $report, $output );

		$sources = array_column( reset( $report['files'] )['messages'], 'source' );

		$this->assertContains( 'PluginCheck.CodeAnalysis.Heredoc.NotAllowed', $sources );
	}
}
