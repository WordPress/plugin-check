<?php
/**
 * Tests for the Admin_AJAX class.
 *
 * @package plugin-check
 */

namespace Admin;

use ReflectionMethod;
use WordPress\Plugin_Check\Admin\Admin_AJAX;
use WP_UnitTestCase;

class Admin_AJAX_Tests extends WP_UnitTestCase {

	protected $admin_ajax;

	public function set_up() {
		parent::set_up();
		$this->admin_ajax = new Admin_AJAX();
	}

	public function test_add_hooks() {
		$this->admin_ajax->add_hooks();
		$this->assertEquals( 10, has_action( 'wp_ajax_plugin_check_run_checks', array( $this->admin_ajax, 'run_checks' ) ) );
		$this->assertEquals( 10, has_action( 'wp_ajax_plugin_check_get_checks_to_run', array( $this->admin_ajax, 'get_checks_to_run' ) ) );
	}

	public function test_get_nonce() {
		$this->assertNotFalse(
			wp_verify_nonce( $this->admin_ajax->get_nonce(), Admin_AJAX::NONCE_KEY )
		);
	}

	public function test_prepare_results_response_filters_messages() {
		$results = new class() {
			public function get_errors() {
				return array(
					'plugin.php' => array(
						3 => array(
							5 => array(
								array(
									'code'    => 'error_code',
									'message' => 'Found <code>eval()</code><img src="x" onerror="alert(1)">',
								),
							),
						),
					),
				);
			}

			public function get_warnings() {
				return array(
					'plugin.php' => array(
						7 => array(
							1 => array(
								array(
									'code'    => 'warning_code',
									'message' => '<strong>Note:</strong> <img src="x" onerror="alert(1)">',
								),
							),
						),
					),
				);
			}
		};

		$method = new ReflectionMethod( Admin_AJAX::class, 'prepare_results_response' );
		$method->setAccessible( true );
		$response = $method->invoke( $this->admin_ajax, $results, array( 'error', 'warning' ) );

		$this->assertSame( 'Found <code>eval()</code>', $response['errors']['plugin.php'][3][5][0]['message'] );
		$this->assertSame( 'error_code', $response['errors']['plugin.php'][3][5][0]['code'] );
		$this->assertSame( '<strong>Note:</strong> ', $response['warnings']['plugin.php'][7][1][0]['message'] );
	}

	public function test_kses_ai_analysis_filters_reasoning_and_recommendation() {
		$method = new ReflectionMethod( Admin_AJAX::class, 'kses_ai_analysis' );
		$method->setAccessible( true );
		$analysis = $method->invoke(
			$this->admin_ajax,
			array(
				'case_1' => array(
					'is_false_positive' => true,
					'reasoning'         => 'Safe <img src="x" onerror="alert(1)">',
					'recommendation'    => 'Use <code>esc_html()</code><iframe src="x"></iframe>',
					'file'              => 'plugin.php',
				),
				'case_2' => 'not an array',
			)
		);

		$this->assertSame( 'Safe ', $analysis['case_1']['reasoning'] );
		$this->assertSame( 'Use <code>esc_html()</code>', $analysis['case_1']['recommendation'] );
		$this->assertTrue( $analysis['case_1']['is_false_positive'] );
		$this->assertSame( 'plugin.php', $analysis['case_1']['file'] );
		$this->assertSame( 'not an array', $analysis['case_2'] );
	}
}
