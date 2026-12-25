<?php
/**
 * Polyfills declared after class members named like keywords.
 *
 * @package test-plugin-wp-functions-compatibility-with-polyfill-file
 */

class Compat_Constants {
	const TRAIT = 1;
}

if ( ! function_exists( 'wp_is_serving_rest_request' ) ) {
	function wp_is_serving_rest_request() {
		return false;
	}
}

interface Compat_Interface {
	function trait();
}

if ( ! function_exists( 'wp_get_development_mode' ) ) {
	function wp_get_development_mode() {
		return '';
	}
}
