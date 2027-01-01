<?php
/**
 * File with an array key function call, but properly guarded.
 *
 * The guard runs before the array is built, so the check must not flag this.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$config = array( get_option( 'plugin_check_example' ) => 'value' );
