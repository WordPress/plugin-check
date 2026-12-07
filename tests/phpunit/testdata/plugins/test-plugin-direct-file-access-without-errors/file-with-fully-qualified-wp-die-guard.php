<?php
/**
 * ABSPATH guard block that calls the global wp_die() with a leading backslash.
 */

if ( ! defined( 'ABSPATH' ) ) {
	\wp_die( 'No direct access.' );
}

add_action( 'init', '__return_true' );
