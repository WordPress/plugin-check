<?php
/**
 * WPINC guard written with a mixed-case Defined() call and a nested block before die.
 */

if ( ! Defined( 'WPINC' ) ) {
	if ( ! headers_sent() ) {
		header( 'HTTP/1.1 403 Forbidden' );
	}
	die();
}

add_action( 'init', '__return_true' );
