<?php
/**
 * File with an ABSPATH guard whose block never exits.
 * This does not protect the file and should be flagged.
 */

if ( ! defined( 'ABSPATH' ) ) {
	echo 'Not allowed.';
}

function my_empty_guard_function() {
	// Some code.
}

add_action( 'init', 'my_empty_guard_function' );
