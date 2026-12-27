<?php
/**
 * ABSPATH guard written with an uppercase DEFINED() call and a nested block before exit.
 */

if ( ! DEFINED( 'ABSPATH' ) ) {
	if ( ! headers_sent() ) {
		header( 'HTTP/1.1 403 Forbidden' );
	}
	exit;
}

add_action( 'init', '__return_true' );
