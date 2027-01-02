<?php
/**
 * Plugin Name: Test Plugin External Admin Menu Links With Non Executable Calls
 * Plugin URI: https://github.com/WordPress/plugin-check
 * Description: Test plugin with menu function calls that only appear in comments and strings.
 * Requires at least: 6.0
 * Requires PHP: 5.6
 * Version: 1.0.0
 * Author: WordPress Performance Team
 * Author URI: https://make.wordpress.org/performance/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: test-plugin-external-admin-menu-links-with-non-executable-calls
 *
 * @package test-plugin-external-admin-menu-links-with-non-executable-calls
 */

// ✅ Calls in comments.
/* add_menu_page( __( 'Help', 'test-plugin-external-admin-menu-links-with-non-executable-calls' ), __( 'Docs', 'test-plugin-external-admin-menu-links-with-non-executable-calls' ), 'manage_options', 'https://example.com/help' ); */
// add_menu_page( 'Help', 'Docs', 'manage_options', 'https://example.com/help' );
# add_menu_page( 'Help', 'Docs', 'manage_options', 'https://example.com/help' );

/**
 * Example: add_menu_page( 'Help', 'Docs', 'manage_options', 'https://example.com/help' );
 */

// ✅ Calls in strings.
$double_quoted = "add_menu_page( __( 'Help', 'qa' ), __( 'Docs', 'qa' ), 'manage_options', 'https://example.com/help' );";
$single_quoted = 'add_menu_page( "Help", "Docs", "manage_options", "https://example.com/help" );';
$heredoc       = <<<EXAMPLE
add_menu_page( 'Help', 'Docs', 'manage_options', 'https://example.com/help' );
EXAMPLE;
