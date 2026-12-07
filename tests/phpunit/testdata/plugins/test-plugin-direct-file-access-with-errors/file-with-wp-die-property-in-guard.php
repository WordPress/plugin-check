<?php
/**
 * ABSPATH guard block that only reads a property named wp_die. It does not stop the request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	echo $handler->wp_die;
}

add_action( 'init', '__return_true' );
