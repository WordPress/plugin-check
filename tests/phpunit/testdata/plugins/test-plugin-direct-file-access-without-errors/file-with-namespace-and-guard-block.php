<?php
/**
 * Namespaced file with a braced ABSPATH guard that contains a nested block before exit.
 */

namespace My_Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	if ( ! headers_sent() ) {
		header( 'HTTP/1.1 403 Forbidden' );
	}
	exit;
}

function my_namespaced_function() {
	// Some code.
}

add_action( 'init', __NAMESPACE__ . '\my_namespaced_function' );
