<?php

namespace Test_Plugin;

defined( 'WPINC' ) or exit( esc_html__( 'No direct access.', 'test-plugin' ) );

function direct_access_or_wpinc() {
	return true;
}
