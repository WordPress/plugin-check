<?php
/**
 * WPINC guard block that only contains a variable named $exit.
 */

if ( ! defined( 'WPINC' ) ) {
	$exit = true;
}

add_action( 'init', '__return_true' );
