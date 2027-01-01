<?php

defined( 'ABSPATH' ) or die( esc_html__( 'No direct access.', 'test-plugin' ) );

function direct_access_or_nested() {
	return true;
}
