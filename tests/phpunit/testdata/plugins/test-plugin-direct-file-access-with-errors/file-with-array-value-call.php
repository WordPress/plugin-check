<?php
/**
 * File with an unguarded function call in an array value position.
 *
 * The counterpart of file-with-array-key-call.php: the same call one step to
 * the right of the arrow must be flagged the same way.
 */

$config = array( 'key' => get_option( 'plugin_check_example' ) );
