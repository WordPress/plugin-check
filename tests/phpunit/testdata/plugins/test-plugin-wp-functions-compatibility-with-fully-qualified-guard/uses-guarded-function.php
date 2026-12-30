<?php
/**
 * Test file with a newer WordPress function guarded by a fully qualified function_exists().
 *
 * @package test-plugin-wp-functions-compatibility-with-fully-qualified-guard
 */

if ( \function_exists( 'wp_get_environment_type' ) ) {
	wp_get_environment_type();
	\wp_get_environment_type();
}
