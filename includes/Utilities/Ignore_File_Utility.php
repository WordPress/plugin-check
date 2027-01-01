<?php
/**
 * Class WordPress\Plugin_Check\Utilities\Ignore_File_Utility
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Utilities;

/**
 * Class providing helpers shared by the opt-in ignore files, `.pcpignore` and `.distignore`.
 *
 * @since 2.3.0
 */
class Ignore_File_Utility {

	/**
	 * Gets the plugin path to read ignore files from, for a plugin being checked.
	 *
	 * @since 2.3.0
	 *
	 * @param string $plugin_basename Plugin basename, or an absolute plugin directory, as returned by the runner.
	 * @return string Plugin directory or main plugin file path.
	 */
	public static function get_plugin_path( $plugin_basename ) {
		return is_dir( $plugin_basename ) ? $plugin_basename : WP_PLUGIN_DIR . '/' . $plugin_basename;
	}

	/**
	 * Resolves the plugin directory that may hold an ignore file.
	 *
	 * Single-file plugins live directly inside the shared plugins directory
	 * and have no dedicated directory of their own to hold an ignore file.
	 * Resolving to WP_PLUGIN_DIR would incorrectly apply exclusions meant for
	 * one plugin to every other plugin scanned from that shared location, so
	 * ignore files are not supported for single-file plugins.
	 *
	 * @since 2.3.0
	 *
	 * @param string $plugin_path Plugin directory or main plugin file path.
	 * @return string|null The normalized, untrailingslashed plugin directory, or null
	 *                     if the plugin is a single-file plugin.
	 */
	public static function resolve_plugin_directory( $plugin_path ) {
		$plugin_directory = is_dir( $plugin_path ) ? $plugin_path : dirname( $plugin_path );
		$plugin_directory = untrailingslashit( wp_normalize_path( $plugin_directory ) );

		if ( untrailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) === $plugin_directory ) {
			return null;
		}

		return $plugin_directory;
	}

	/**
	 * Adds file and directory exclusions to the current scan.
	 *
	 * @since 2.3.0
	 *
	 * @param array{directories: array, files: array} $exclusions Exclusions, anchored to the plugin root.
	 */
	public static function add_exclusions( array $exclusions ) {
		add_filter(
			'wp_plugin_check_ignore_directories',
			static function ( $directories ) use ( $exclusions ) {
				return array_unique( array_merge( $directories, $exclusions['directories'] ) );
			}
		);

		add_filter(
			'wp_plugin_check_ignore_files',
			static function ( $files ) use ( $exclusions ) {
				return array_unique( array_merge( $files, $exclusions['files'] ) );
			}
		);
	}
}
