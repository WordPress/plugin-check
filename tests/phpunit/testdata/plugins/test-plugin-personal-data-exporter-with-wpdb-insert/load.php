<?php
/**
 * Plugin Name: Test Plugin Personal Data Exporter With WPDB Insert
 * Plugin URI: https://github.com/WordPress/plugin-check
 * Description: Test plugin for the Personal Data Exporter check — creates a table with personal columns but does not register a data exporter.
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Version: 1.0.0
 * Author: WordPress Performance Team
 * Author URI: https://make.wordpress.org/performance/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: test-plugin-personal-data-exporter-wpdb
 *
 * @package test-plugin-personal-data-exporter-wpdb
 */

/**
 * Creates the subscribers table.
 */
function test_pde_wpdb_create_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}test_pde_subscribers (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			email varchar(100) NOT NULL,
			PRIMARY KEY  (id)
		)"
	);
}
register_activation_hook( __FILE__, 'test_pde_wpdb_create_table' );
