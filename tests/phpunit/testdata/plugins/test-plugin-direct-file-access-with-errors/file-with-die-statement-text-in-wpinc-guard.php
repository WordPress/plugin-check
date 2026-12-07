<?php
/**
 * WPINC guard block that only echoes a string shaped like a die statement.
 */

if ( ! defined( 'WPINC' ) ) {
	echo "die();";
}

add_action( 'init', '__return_true' );
