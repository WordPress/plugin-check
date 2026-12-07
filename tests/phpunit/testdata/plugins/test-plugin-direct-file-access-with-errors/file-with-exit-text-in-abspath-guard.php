<?php
/**
 * ABSPATH guard block that only contains the word "exit" inside a string.
 */

if ( ! defined( 'ABSPATH' ) ) {
	echo 'Please exit this page.';
}

add_action( 'init', '__return_true' );
