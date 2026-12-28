<?php
/**
 * Tests for the Trademarks_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Plugin_Repo\Trademarks_Check;

class Trademarks_Check_Tests extends WP_UnitTestCase {

	public function test_trademarks_without_errors() {
		$trademarks_check = new Trademarks_Check();
		$check_context    = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-trademarks-without-errors/load.php' );
		$check_result     = new Check_Result( $check_context );

		$trademarks_check->run( $check_result );

		$errors   = $check_result->get_errors();
		$warnings = $check_result->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertEmpty( $warnings );

		$this->assertSame( 0, $check_result->get_error_count() );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}

	/**
	 * @dataProvider data_trademarks_check
	 */
	public function test_trademarks_with_different_scenarios( $type_flag, $plugin_basename, $expected_file, $expected_error ) {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . $plugin_basename );
		$check_result  = new Check_Result( $check_context );

		$check = new Trademarks_Check( $type_flag );
		$check->run( $check_result );

		$warnings = $check_result->get_warnings();

		$this->assertNotEmpty( $warnings );
		$this->assertArrayHasKey( $expected_file, $warnings );
		$this->assertSame( 1, $check_result->get_warning_count() );

		$this->assertTrue( isset( $warnings[ $expected_file ][0][0][0] ) );
		$this->assertSame( 'trademarked_term', $warnings[ $expected_file ][0][0][0]['code'] );
		$this->assertSame( $expected_error, $warnings[ $expected_file ][0][0][0]['message'] );
	}

	public function data_trademarks_check() {
		return array(
			'Plugin readme - Test Plugin with readme'     => array(
				Trademarks_Check::TYPE_README,
				'test-trademarks-plugin-readme-errors/load.php',
				'readme.txt',
				'The plugin name includes a restricted term. Your chosen plugin name - "Test Plugin with readme" - contains the restricted term "plugin" which cannot be used at all in your plugin name.',
			),
			'Plugin header - Test Trademarks Plugin Header Name Errors' => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-name-errors/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "Test Trademarks Plugin Header Name Errors" - contains the restricted term "plugin" which cannot be used at all in your plugin name.',
			),
			'Plugin slug - test-trademarks-plugin-header-slug-errors' => array(
				Trademarks_Check::TYPE_SLUG,
				'test-trademarks-plugin-header-slug-errors/load.php',
				'load.php',
				'The plugin slug includes a restricted term. Your plugin slug - "test-trademarks-plugin-header-slug-errors" - contains the restricted term "plugin" which cannot be used at all in your plugin slug.',
			),
			'Plugin headers - WooCommerce Example String' => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-woocommerce-string/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "WooCommerce Example String" - contains the restricted term "woocommerce" which cannot be used within in your plugin name, unless your plugin name contains one of the allowed patterns: "for woocommerce", "with woocommerce", "using woocommerce", or "and woocommerce". The term must still not appear anywhere else in your name.',
			),
			'Plugin headers - WP Example String'          => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-acronym/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "WP Example String" - contains the restricted term "wp" which cannot be used at all in your plugin name.',
			),
			'Plugin headers - WooCommerce String for WooCommerce' => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-woocommerce-string-for-woocommerce/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "WooCommerce String for WooCommerce" - contains the restricted term "woocommerce" which cannot be used within in your plugin name, unless your plugin name contains one of the allowed patterns: "for woocommerce", "with woocommerce", "using woocommerce", or "and woocommerce". The term must still not appear anywhere else in your name.',
			),
			'Plugin headers - WordPress String for WooCommerce' => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-wordpress-string-for-woocommerce/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "WordPress String for WooCommerce" - contains the restricted term "wordpress" which cannot be used at all in your plugin name.',
			),
			'Plugin headers portmanteaus'                 => array(
				Trademarks_Check::TYPE_NAME,
				'test-trademarks-plugin-header-portmanteaus/load.php',
				'load.php',
				'The plugin name includes a restricted term. Your chosen plugin name - "WooXample" - contains the restricted term "woo" which cannot be used at all in your plugin name.',
			),
		);
	}

	public function test_trademarks_with_for_woocommerce_exceptions() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-trademarks-plugin-header-example-string-for-woocommerce/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Trademarks_Check( Trademarks_Check::TYPE_NAME );
		$check->run( $check_result );

		$warnings = $check_result->get_warnings();

		$this->assertEmpty( $warnings );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}

	public function test_trademarks_with_for_woocommerce_exception_not_at_end() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-trademarks-plugin-header-for-woocommerce-in-middle/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Trademarks_Check( Trademarks_Check::TYPE_NAME );
		$check->run( $check_result );

		$this->assertEmpty( $check_result->get_warnings() );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}

	public function test_single_file_plugin_without_error_for_trademarks() {
		$plugin_file      = WP_PLUGIN_DIR . '/single-file-plugin.php';
		$trademarks_check = new Trademarks_Check();
		$check_context    = new Check_Context( $plugin_file );
		$check_result     = new Check_Result( $check_context );

		file_put_contents( $plugin_file, "<?php\n/**\n * Plugin Name: Example\n */\n" );

		try {
			$trademarks_check->run( $check_result );
		} finally {
			if ( file_exists( $plugin_file ) ) {
				unlink( $plugin_file );
			}
		}

		$errors   = $check_result->get_errors();
		$warnings = $check_result->get_warnings();

		$this->assertEmpty( $errors );
		$this->assertEmpty( $warnings );

		$this->assertSame( 0, $check_result->get_error_count() );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}

	public function test_short_terms_inside_words_are_not_flagged_in_name() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-trademarks-plugin-header-wc-substring/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Trademarks_Check( Trademarks_Check::TYPE_NAME );
		$check->run( $check_result );

		$this->assertEmpty( $check_result->get_warnings() );
		$this->assertSame( 0, $check_result->get_warning_count() );
	}

	/**
	 * @dataProvider data_short_term_slugs
	 */
	public function test_short_terms_are_matched_as_whole_tokens( $slug, $expected ) {
		$check  = new Trademarks_Check();
		$method = new ReflectionMethod( $check, 'has_trademarked_slug' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( $check, $slug ) );
	}

	public function data_short_term_slugs() {
		return array(
			'flowchart'     => array( 'diagram-flowchart-tool', false ),
			'showcase'      => array( 'product-showcase', false ),
			'newcomer'      => array( 'newcomer-guide', false ),
			'cowpea'        => array( 'cowpea-recipes', false ),
			'wc prefix'     => array( 'wc-extra-fees', 'wc' ),
			'wc suffix'     => array( 'extra-fees-wc', 'wc' ),
			'wc middle'     => array( 'extra-wc-fees', 'wc' ),
			'wp prefix'     => array( 'wp-helper', 'wp' ),
			'wc only'       => array( 'wc', 'wc' ),
			'long term sub' => array( 'my-wordpress-tool', 'wordpress' ),
		);
	}
}
