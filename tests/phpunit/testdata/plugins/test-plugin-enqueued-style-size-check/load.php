<?php
/**
 * File contains errors for the enqueued style sizes check.
 */

add_action(
	'wp_enqueue_scripts',
	function() {
		// Dependencies served from outside the plugin directory, created on the fly so the test
		// does not rely on any particular core stylesheet being present.
		$uploads = wp_upload_dir();
		$basedir = trailingslashit( $uploads['basedir'] );
		$baseurl = trailingslashit( $uploads['baseurl'] );

		$dependency            = $basedir . 'plugin-check-external-dependency.css';
		$transitive_dependency = $basedir . 'plugin-check-external-transitive-dependency.css';

		if ( ! file_exists( $dependency ) ) {
			file_put_contents( $dependency, str_repeat( 'a', 1000 ) );
		}
		if ( ! file_exists( $transitive_dependency ) ) {
			file_put_contents( $transitive_dependency, str_repeat( 'b', 500 ) );
		}

		// A transitive dependency: the direct dependency (1000 bytes) itself depends on this one (500 bytes).
		wp_register_style(
			'plugin_check_external_transitive_dependency',
			$baseurl . 'plugin-check-external-transitive-dependency.css',
			array(),
			'1.0.0'
		);
		wp_register_style(
			'plugin_check_external_dependency',
			$baseurl . 'plugin-check-external-dependency.css',
			array( 'plugin_check_external_transitive_dependency' ),
			'1.0.0'
		);

		// A remote dependency whose size can't be read locally; it must be skipped, not fatal.
		wp_register_style(
			'plugin_check_remote_dependency',
			'https://cdn.example.com/remote-dependency.css',
			array(),
			'1.0.0'
		);

		// Style size is 34 bytes.
		wp_enqueue_style(
			'plugin_check_test_style',
			plugin_dir_url( __FILE__ ) . 'test-style.css',
			array( 'plugin_check_external_dependency', 'plugin_check_remote_dependency' )
		);

		wp_add_inline_style(
			'plugin_check_test_style',
			'*{outline:none;}'
		);
	}
);

