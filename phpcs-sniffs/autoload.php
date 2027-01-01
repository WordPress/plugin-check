<?php
/**
 * Autoloader for the Plugin Check sniffs.
 *
 * Allows the sniffs to be referenced by file path, without being registered in PHPCS `installed_paths`.
 *
 * @package PluginCheck
 */

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'PluginCheckCS\\PluginCheck\\';

		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}

		$file = __DIR__ . '/PluginCheck/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
);
