<?php
/**
 * Plugin Name: Test Plugin External Admin Menu Links With Complex Arguments
 * Plugin URI: https://github.com/WordPress/plugin-check
 * Description: Test plugin with external URLs in admin menu functions after arguments that contain commas.
 * Requires at least: 6.0
 * Requires PHP: 5.6
 * Version: 1.0.0
 * Author: WordPress Performance Team
 * Author URI: https://make.wordpress.org/performance/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: test-plugin-external-admin-menu-links-with-complex-arguments
 *
 * @package test-plugin-external-admin-menu-links-with-complex-arguments
 */

// ❌ Translated titles.
add_menu_page(
	__( 'Documentation', 'test-plugin-external-admin-menu-links-with-complex-arguments' ),
	__( 'Docs', 'test-plugin-external-admin-menu-links-with-complex-arguments' ),
	'manage_options',
	'https://example.com/docs'
);

// ❌ Titles that contain commas, brackets and escaped quotes.
add_menu_page(
	'Help, Docs (and more)',
	'What\'s new, and what\'s next',
	'manage_options',
	'https://example.com/help'
);

// ❌ Nested function calls and arrays.
add_menu_page(
	sprintf( __( '%1$s, %2$s', 'test-plugin-external-admin-menu-links-with-complex-arguments' ), 'Support', 'Docs' ),
	implode( ' ', array( 'Get', 'Support' ) ),
	apply_filters( 'test_plugin_capability', 'manage_options' ),
	'https://example.com/support'
);

// ❌ Comments between the arguments.
add_menu_page(
	'Forum', // The page's title, not shown.
	'Forum', /* The menu's title, shown. */
	'manage_options',
	'https://example.com/forum'
);

// ❌ Comment right before the URL.
add_menu_page(
	'Blog',
	'Blog',
	'manage_options',
	/* External link. */ 'https://example.com/blog'
);

// ✅ Translated titles with an internal slug.
add_menu_page(
	__( 'Settings', 'test-plugin-external-admin-menu-links-with-complex-arguments' ),
	__( 'Settings', 'test-plugin-external-admin-menu-links-with-complex-arguments' ),
	'manage_options',
	'test-plugin-settings',
	'test_plugin_settings_page',
	'https://example.com/icon.svg'
);
