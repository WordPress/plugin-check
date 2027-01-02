<?php
/**
 * Plugin Name: Test Plugin Usage Tracking Consent without errors
 * Plugin URI: https://github.com/WordPress/plugin-check
 * Description: Test plugin for the Usage Tracking Consent check.
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Version: 1.0.0
 * Author: WordPress Performance Team
 * Author URI: https://make.wordpress.org/performance/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: test-plugin-usage-tracking-consent-without-errors
 *
 * @package test-plugin-usage-tracking-consent-without-errors
 */

if ( 'yes' === get_option( 'tputc_allow_tracking', 'no' ) ) {
	wp_remote_post( 'https://example.com/usage', array( 'body' => array( 'php' => PHP_VERSION ) ) );
}

add_action(
	'admin_notices',
	function () {
		?>
		<label>
			<input type="checkbox" name="tputc_share_usage" value="1" <?php checked( get_option( 'tputc_share_usage' ), '1' ); ?>>
			Share usage data
		</label>
		<?php
	}
);
