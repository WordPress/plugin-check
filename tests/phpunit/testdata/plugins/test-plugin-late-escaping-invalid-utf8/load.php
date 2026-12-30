<?php
/**
 * Plugin Name: Test Plugin Late Escaping with invalid UTF-8
 * Plugin URI: https://github.com/WordPress/plugin-check
 * Requires at least: 6.0
 * Requires PHP: 5.6
 * Version: 1.0.0 Beta
 * Author: WordPress Performance Team
 * Author URI: https://make.wordpress.org/performance/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: Test-plugin-check_errors
 * Domain Path: /languages
 *
 * @package test-plugin-check-errors
 */

echo $test_plugin_before;

// The next line contains a byte that is not valid UTF-8, as in files saved as ISO-8859-1.
echo "Café $test_plugin_name";

echo $test_plugin_after;
