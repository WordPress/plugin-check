<?php
/**
 * Namespaced file with an ABSPATH guard block that never exits.
 */

namespace My_Plugin;

if ( ! defined( 'ABSPATH' ) ) {
}

add_action( 'init', '__return_true' );
