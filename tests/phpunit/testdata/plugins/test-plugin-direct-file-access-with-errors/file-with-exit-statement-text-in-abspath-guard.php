<?php
/**
 * ABSPATH guard block that only echoes a string shaped like an exit statement.
 */

if ( ! defined( 'ABSPATH' ) ) {
	echo 'exit;';
}

add_action( 'init', '__return_true' );
