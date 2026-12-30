<?php
/**
 * Class Enqueued_Scripts_Size_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks\Performance;

use WordPress\Plugin_Check\Checker\Checks\Abstract_Enqueued_Size_Check;

/**
 * Check for enqueued script sizes.
 *
 * @since 1.0.0
 */
class Enqueued_Scripts_Size_Check extends Abstract_Enqueued_Size_Check {

	/**
	 * Returns the name of the global that holds the scripts registry.
	 *
	 * @since 2.3.0
	 *
	 * @return string The global name.
	 */
	protected function get_registry_global() {
		return 'wp_scripts';
	}

	/**
	 * Returns the scripts registry.
	 *
	 * @since 2.3.0
	 *
	 * @return \WP_Scripts The registry.
	 */
	protected function get_registry() {
		return wp_scripts();
	}

	/**
	 * Prints the enqueued scripts so the registry marks them as done.
	 *
	 * @since 2.3.0
	 */
	protected function print_items() {
		wp_scripts()->do_head_items();
		wp_scripts()->do_footer_items();
	}

	/**
	 * Returns the code for the size warning.
	 *
	 * @since 2.3.0
	 *
	 * @return string The warning code.
	 */
	protected function get_warning_code() {
		return 'EnqueuedScriptsSize.ScriptSizeGreaterThanThreshold';
	}

	/**
	 * Builds the warning message for a script that pushes the plugin over the size threshold.
	 *
	 * Reports the plugin's own scripts and their dependencies as separate figures, falling back to a
	 * shorter message when nothing measurable comes from dependencies.
	 *
	 * @since 2.3.0
	 *
	 * @param int    $asset_size      Size of the individual script being flagged, in bytes.
	 * @param string $url             The URL the scripts were measured on.
	 * @param int    $plugin_size     Combined size of the plugin's own scripts, in bytes.
	 * @param int    $dependency_size Combined size of their dependencies, in bytes.
	 * @param int    $total_size      Combined size of the plugin's scripts and their dependencies, in bytes.
	 * @return string The warning message.
	 */
	protected function get_size_warning_message( $asset_size, $url, $plugin_size, $dependency_size, $total_size ) {
		if ( $dependency_size > 0 ) {
			return sprintf(
				/* translators: 1: script file size. 2: tested URL. 3: total size of the plugin's own scripts. 4: total size of their dependencies. 5: combined total size. 6: threshold file size. */
				__( 'This script has a size of %1$s. The scripts from this plugin on %2$s total %3$s, and their dependencies add a further %4$s, for a combined %5$s, which exceeds the script size threshold of %6$s.', 'plugin-check' ),
				size_format( $asset_size ),
				$url,
				size_format( $plugin_size ),
				size_format( $dependency_size ),
				size_format( $total_size ),
				size_format( $this->threshold_size )
			);
		}

		return sprintf(
			/* translators: 1: script file size. 2: tested URL. 3: total size of the plugin's own scripts. 4: threshold file size. */
			__( 'This script has a size of %1$s. The scripts from this plugin on %2$s total %3$s, which exceeds the script size threshold of %4$s.', 'plugin-check' ),
			size_format( $asset_size ),
			$url,
			size_format( $plugin_size ),
			size_format( $this->threshold_size )
		);
	}

	/**
	 * Gets the description for the check.
	 *
	 * Every check must have a short description explaining what the check does.
	 *
	 * @since 1.1.0
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return sprintf(
			/* translators: %s: Script size threshold. */
			__( 'Checks whether the cumulative size of all scripts enqueued on a page exceeds %s.', 'plugin-check' ),
			size_format( $this->threshold_size )
		);
	}
}
