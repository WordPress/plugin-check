<?php
/**
 * Tests for the Personal_Data_Exporter_Check class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Plugin_Repo\Personal_Data_Exporter_Check;

class Personal_Data_Exporter_Check_Tests extends WP_UnitTestCase {

	public function test_plugin_with_personal_data_but_no_exporter_triggers_warning() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-personal-data-exporter-with-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Personal_Data_Exporter_Check();
		$check->run( $check_result );

		$warnings = $check_result->get_warnings();

		$this->assertNotEmpty( $warnings );

		$found = false;
		foreach ( $warnings as $file_warnings ) {
			foreach ( $file_warnings as $line_warnings ) {
				foreach ( $line_warnings as $col_warnings ) {
					foreach ( $col_warnings as $warning ) {
						if ( isset( $warning['code'] ) && 'missing_personal_data_exporter' === $warning['code'] ) {
							$found = true;
							break 4;
						}
					}
				}
			}
		}

		$this->assertTrue( $found, 'Expected missing_personal_data_exporter warning was not found.' );
	}

	public function test_plugin_with_personal_data_and_exporter_has_no_warning() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-personal-data-exporter-without-errors/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Personal_Data_Exporter_Check();
		$check->run( $check_result );

		$found = false;
		foreach ( $check_result->get_warnings() as $file_warnings ) {
			foreach ( $file_warnings as $line_warnings ) {
				foreach ( $line_warnings as $col_warnings ) {
					foreach ( $col_warnings as $warning ) {
						if ( isset( $warning['code'] ) && 'missing_personal_data_exporter' === $warning['code'] ) {
							$found = true;
							break 4;
						}
					}
				}
			}
		}

		$this->assertFalse( $found, 'Unexpected missing_personal_data_exporter warning was found.' );
	}

	public function test_plugin_with_no_personal_data_has_no_warning() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-safe-redirect/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Personal_Data_Exporter_Check();
		$check->run( $check_result );

		$found = false;
		foreach ( $check_result->get_warnings() as $file_warnings ) {
			foreach ( $file_warnings as $line_warnings ) {
				foreach ( $line_warnings as $col_warnings ) {
					foreach ( $col_warnings as $warning ) {
						if ( isset( $warning['code'] ) && 'missing_personal_data_exporter' === $warning['code'] ) {
							$found = true;
							break 4;
						}
					}
				}
			}
		}

		$this->assertFalse( $found, 'Unexpected missing_personal_data_exporter warning on a plugin with no personal data.' );
	}

	public function test_plugin_with_personal_table_no_exporter_triggers_warning() {
		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-personal-data-exporter-with-wpdb-insert/load.php' );
		$check_result  = new Check_Result( $check_context );

		$check = new Personal_Data_Exporter_Check();
		$check->run( $check_result );

		$warnings = $check_result->get_warnings();

		$this->assertNotEmpty( $warnings );

		$found = false;
		foreach ( $warnings as $file_warnings ) {
			foreach ( $file_warnings as $line_warnings ) {
				foreach ( $line_warnings as $col_warnings ) {
					foreach ( $col_warnings as $warning ) {
						if ( isset( $warning['code'] ) && 'missing_personal_data_exporter' === $warning['code'] ) {
							$found = true;
							break 4;
						}
					}
				}
			}
		}

		$this->assertTrue( $found, 'Expected missing_personal_data_exporter warning for the personal table was not found.' );
	}

	/**
	 * @dataProvider data_detection_rules
	 */
	public function test_detection_rules( $code, $expected_lines ) {
		$this->assertSame( $expected_lines, $this->get_warning_lines( array( 'load.php' => "<?php\n" . $code ) ) );
	}

	public function data_detection_rules() {
		return array(
			'personal user meta key'            => array(
				<<<'PHP'
update_user_meta( 1, 'billing_phone', 'x' );
PHP
				,
				array( 2 ),
			),
			'generic user meta key'             => array(
				<<<'PHP'
update_user_meta( 1, 'view_count', 'x' );
PHP
				,
				array(),
			),
			'ip address is not an address'      => array(
				<<<'PHP'
update_user_meta( 1, 'last_ip_address', 'x' );
PHP
				,
				array(),
			),
			'class constant key'                => array(
				<<<'PHP'
class A { const KEY = 'user_' . 'email'; function s() { update_user_meta( 1, self::KEY, 'x' ); } }
PHP
				,
				array( 2 ),
			),
			'same constant name in two classes' => array(
				<<<'PHP'
class A { const KEY = 'view_count'; }
class B { const KEY = 'email'; }
update_user_meta( 1, A::KEY, 'x' );
update_user_meta( 1, B::KEY, 'x' );
PHP
			,
				array( 5 ),
			),
			'bare name is not a class constant' => array(
				<<<'PHP'
define( 'KEY', 'email' );
class A { const KEY = 'view_count'; function s() { update_user_meta( 1, KEY, 'x' ); } }
PHP
			,
				array( 3 ),
			),
			'constant after a class is global'  => array(
				<<<'PHP'
class A { const KEY = 'email'; }
const KEY = 'view_count';
update_user_meta( 1, A::KEY, 'x' );
PHP
			,
				array( 4 ),
			),
			'conditional define keeps both'     => array(
				<<<'PHP'
if ( $a ) { define( 'K', 'email' ); } else { define( 'K', 'views' ); }
update_user_meta( 1, K, 'x' );
PHP
			,
				array( 3 ),
			),
			'personal key containing screen_'   => array(
				<<<'PHP'
update_user_meta( 1, 'profile_screen_name', 'x' );
PHP
			,
				array( 2 ),
			),
			'unresolved key'                    => array(
				<<<'PHP'
update_user_meta( 1, $key, 'x' );
PHP
				,
				array(),
			),
			'fully qualified call'              => array(
				<<<'PHP'
\update_user_meta( 1, 'email', 'x' );
PHP
				,
				array( 2 ),
			),
			'comment only'                      => array(
				<<<'PHP'
// update_user_meta( 1, 'email', 'x' );
PHP
				,
				array(),
			),
			'nullsafe method'                   => array(
				<<<'PHP'
$repo?->update_user_meta( 1, 'email' );
PHP
				,
				array(),
			),
			'every match is reported'           => array(
				<<<'PHP'
update_user_meta( 1, 'email', 'x' );
add_comment_meta( 1, 'phone', 'x' );
PHP
				,
				array( 2, 3 ),
			),
			'post meta email'                   => array(
				<<<'PHP'
update_post_meta( 1, '_from_email', 'x' );
PHP
				,
				array( 2 ),
			),
			'post meta setting'                 => array(
				<<<'PHP'
update_post_meta( 1, '_email_template', 'x' );
PHP
				,
				array(),
			),
			'user metadata'                     => array(
				<<<'PHP'
update_metadata( 'user', 1, 'phone', 'x' );
PHP
				,
				array( 2 ),
			),
			'registered user meta'              => array(
				<<<'PHP'
register_meta( 'user', 'oauth_token', array() );
PHP
				,
				array( 2 ),
			),
			'user option'                       => array(
				<<<'PHP'
update_user_option( 1, 'avatar', 'x' );
PHP
				,
				array( 2 ),
			),
			'profile screen fields'             => array(
				<<<'PHP'
add_action( 'show_user_profile', 'f' );
update_user_meta( 1, 'mastodon', 'x' );
PHP
				,
				array( 3 ),
			),
			'profile screen with notice key'    => array(
				<<<'PHP'
add_action( 'show_user_profile', 'f' );
update_user_meta( 1, 'dismissed_notice', 1 );
PHP
				,
				array(),
			),
			'contact methods'                   => array(
				<<<'PHP'
add_filter( 'user_contactmethods', 'f' );
PHP
				,
				array( 2 ),
			),
			'eraser without exporter'           => array(
				<<<'PHP'
add_filter( 'wp_privacy_personal_data_erasers', 'f' );
PHP
				,
				array( 2 ),
			),
			'insert without table definition'   => array(
				<<<'PHP'
$wpdb->insert( 't', array( 'email' => 'x' ) );
PHP
				,
				array(),
			),
			'table column by concatenation'     => array(
				<<<'PHP'
$sql = 'CREATE TABLE t (' .
'user_id bigint(20),' .
'KEY user_id (user_id))';
PHP
				,
				array( 3 ),
			),
			'table with ip only'                => array(
				<<<'PHP'
$sql = 'CREATE TABLE t ( ip varchar(45), visitor_hash char(32) )';
PHP
				,
				array(),
			),
			'exporter added by wrapper'         => array(
				<<<'PHP'
update_user_meta( 1, 'email', 'x' );
$wp->addFilter( 'wp_privacy_personal_data_exporters', 'f' );
PHP
				,
				array(),
			),
			'exporter hook in constant'         => array(
				<<<'PHP'
update_user_meta( 1, 'email', 'x' );
const HOOK = 'wp_privacy_personal_data_exporters';
PHP
				,
				array(),
			),
			'profile data filter'               => array(
				<<<'PHP'
update_user_meta( 1, 'email', 'x' );
add_filter( 'wp_privacy_additional_user_profile_data', 'f' );
PHP
				,
				array(),
			),
			'core exported user meta'           => array(
				<<<'PHP'
update_user_meta( 1, 'first_name', 'x' );
update_metadata( 'user', 1, 'last_name', 'x' );
PHP
			,
				array(),
			),
			'core name on profile screen'       => array(
				<<<'PHP'
add_action( 'show_user_profile', 'f' );
update_user_meta( 1, 'first_name', 'x' );
PHP
			,
				array(),
			),
			'core name on comment meta'         => array(
				<<<'PHP'
add_comment_meta( 1, 'first_name', 'x' );
PHP
			,
				array( 2 ),
			),
			'core name as user option'          => array(
				<<<'PHP'
update_user_option( 1, 'last_name', 'x' );
PHP
			,
				array( 2 ),
			),
			'contact methods not added'         => array(
				<<<'PHP'
apply_filters( 'user_contactmethods', array() );
remove_filter( 'user_contactmethods', 'f' );
PHP
			,
				array(),
			),
			'contact methods by loader'         => array(
				<<<'PHP'
$this->loader->add_filter( 'user_contactmethods', $p, 'f' );
PHP
			,
				array( 2 ),
			),
			'escaped line breaks in table'      => array(
				<<<'PHP'
$sql = "CREATE TABLE t (\n\tid int,\n\temail varchar(100)\n)";
PHP
			,
				array( 2 ),
			),
			'typed constant'                    => array(
				<<<'PHP'
class A { const string KEY = 'email'; }
update_user_meta( 1, A::KEY, 'x' );
PHP
			,
				array( 3 ),
			),
			'second constant in one statement'  => array(
				<<<'PHP'
const A = 'views', B = 'email';
update_user_meta( 1, B, 'x' );
PHP
			,
				array( 3 ),
			),
			'personal key with a UI word'       => array(
				<<<'PHP'
update_user_meta( 1, 'tour_guest_email', 'x' );
update_post_meta( 1, 'tour_booking_phone', 'x' );
PHP
			,
				array( 2, 3 ),
			),
			'mail is not email'                 => array(
				<<<'PHP'
update_user_meta( 1, 'enable_mail_alerts', 'x' );
update_user_meta( 1, 'disable_mail', 'x' );
update_user_meta( 1, 'the_mail_sent', 'x' );
PHP
			,
				array(),
			),
			'email written with a separator'    => array(
				<<<'PHP'
update_user_meta( 1, 'user_e_mail', 'x' );
update_user_meta( 1, 'e-mail', 'x' );
PHP
			,
				array( 2, 3 ),
			),
			'unresolved key on profile screen'  => array(
				<<<'PHP'
add_action( 'show_user_profile', 'f' );
update_user_meta( 1, $key, 'x' );
PHP
			,
				array( 3 ),
			),
			'removed profile screen hook'       => array(
				<<<'PHP'
remove_action( 'show_user_profile', 'f' );
update_user_meta( 1, 'mastodon', 'x' );
PHP
			,
				array(),
			),
			'core nickname and description'     => array(
				<<<'PHP'
add_action( 'edit_user_profile', 'f' );
update_user_meta( 1, 'nickname', 'x' );
update_user_meta( 1, 'description', 'x' );
PHP
			,
				array(),
			),
			'inherited constant'                => array(
				<<<'PHP'
class A extends B { function s() { update_user_meta( 1, self::KEY, 'x' ); } }
class C { const KEY = 'email'; }
PHP
			,
				array(),
			),
			'constant through this'             => array(
				<<<'PHP'
class A { const KEY = 'email'; function s() { update_user_meta( 1, $this::KEY, 'x' ); } }
PHP
			,
				array( 2 ),
			),
			'enum constant'                     => array(
				<<<'PHP'
enum E: string { const K = 'email'; }
update_user_meta( 1, E::K, 'x' );
PHP
			,
				array( 3 ),
			),
		);
	}

	public function test_tests_and_bundled_libraries_are_skipped() {
		$code  = "<?php\nupdate_user_meta( 1, 'email', 'x' );";
		$files = array(
			'load.php'                            => '<?php',
			'tests/bootstrap.php'                 => $code,
			'libs/action-scheduler/scheduler.php' => $code,
			'freemius/start.php'                  => $code,
		);

		$this->assertSame( array(), $this->get_warning_lines( $files ) );
	}

	private function get_warning_lines( array $files ) {
		$dir = get_temp_dir() . 'pcp-pde-' . wp_generate_password( 12, false ) . '/';

		foreach ( $files as $path => $code ) {
			wp_mkdir_p( dirname( $dir . $path ) );
			file_put_contents( $dir . $path, $code );
		}

		$check_result = new Check_Result( new Check_Context( $dir . 'load.php' ) );
		( new Personal_Data_Exporter_Check() )->run( $check_result );

		$lines = array();
		foreach ( $check_result->get_warnings() as $file_warnings ) {
			$lines = array_merge( $lines, array_keys( $file_warnings ) );
		}
		sort( $lines );

		return $lines;
	}
}
