<?php
/**
 * ABSPATH guard block that calls wp_die().
 */

if ( ! defined( 'ABSPATH' ) ) {
	wp_die( 'No direct access.' );
}

add_action( 'init', '__return_true' );
