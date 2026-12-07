<?php
/**
 * A guard that only exists inside a string. It does not protect the file.
 */

echo "if ( ! defined( 'ABSPATH' ) ) { exit; }";

add_action( 'init', '__return_true' );
