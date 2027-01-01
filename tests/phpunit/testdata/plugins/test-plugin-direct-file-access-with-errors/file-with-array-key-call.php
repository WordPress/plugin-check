<?php
/**
 * File with an unguarded function call in an array key position.
 *
 * Array keys are expressions and run when the array is built, so this file
 * executes code when it is accessed directly.
 */

$config = array( get_option( 'plugin_check_example' ) => 'value' );
