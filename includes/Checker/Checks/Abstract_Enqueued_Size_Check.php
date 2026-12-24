<?php
/**
 * Class Abstract_Enqueued_Size_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks;

use Exception;
use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Preparations\Demo_Posts_Creation_Preparation;
use WordPress\Plugin_Check\Checker\With_Shared_Preparations;
use WordPress\Plugin_Check\Traits\Amend_Check_Result;
use WordPress\Plugin_Check\Traits\Stable_Check;
use WordPress\Plugin_Check\Traits\URL_Aware;

/**
 * Base class for checks that measure the size of the assets a plugin enqueues, including their dependencies.
 *
 * @since 2.3.0
 */
abstract class Abstract_Enqueued_Size_Check extends Abstract_Runtime_Check implements With_Shared_Preparations {

	use Amend_Check_Result;
	use Stable_Check;
	use URL_Aware;

	/**
	 * Threshold for the combined asset size to surface a warning for.
	 *
	 * @since 2.3.0
	 * @var int
	 */
	protected $threshold_size;

	/**
	 * List of viewable post types.
	 *
	 * @since 2.3.0
	 * @var array
	 */
	private $viewable_post_types;

	/**
	 * Set the threshold size for asset sizes to surface warnings.
	 *
	 * @since 2.3.0
	 *
	 * @param int $threshold_size The threshold in bytes for asset size to surface warnings.
	 */
	public function __construct( $threshold_size = 300000 ) {
		$this->threshold_size = $threshold_size;
	}

	/**
	 * Returns the name of the global that holds the dependencies registry, e.g. 'wp_scripts'.
	 *
	 * @since 2.3.0
	 *
	 * @return string The global name.
	 */
	abstract protected function get_registry_global();

	/**
	 * Returns the dependencies registry, creating it if needed.
	 *
	 * @since 2.3.0
	 *
	 * @return \WP_Dependencies The registry.
	 */
	abstract protected function get_registry();

	/**
	 * Prints the enqueued items so the registry marks them as done.
	 *
	 * @since 2.3.0
	 */
	abstract protected function print_items();

	/**
	 * Returns the code for the size warning.
	 *
	 * @since 2.3.0
	 *
	 * @return string The warning code.
	 */
	abstract protected function get_warning_code();

	/**
	 * Builds the warning message for an asset that pushes the plugin over the size threshold.
	 *
	 * @since 2.3.0
	 *
	 * @param int    $asset_size      Size of the individual asset being flagged, in bytes.
	 * @param string $url             The URL the assets were measured on.
	 * @param int    $plugin_size     Combined size of the plugin's own assets, in bytes.
	 * @param int    $dependency_size Combined size of their dependencies, in bytes.
	 * @param int    $total_size      Combined size of the plugin's assets and their dependencies, in bytes.
	 * @return string The warning message.
	 */
	abstract protected function get_size_warning_message( $asset_size, $url, $plugin_size, $dependency_size, $total_size );

	/**
	 * Gets the categories for the check.
	 *
	 * Every check must have at least one category.
	 *
	 * @since 2.3.0
	 *
	 * @return array The categories for the check.
	 */
	public function get_categories() {
		return array( Check_Categories::CATEGORY_PERFORMANCE );
	}

	/**
	 * Runs this preparation step for the environment and returns a cleanup function.
	 *
	 * @since 2.3.0
	 *
	 * @return callable Cleanup function to revert any changes made here.
	 *
	 * @throws Exception Thrown when preparation fails.
	 */
	public function prepare() {
		$global   = $this->get_registry_global();
		$original = isset( $GLOBALS[ $global ] ) ? $GLOBALS[ $global ] : null;

		// Backup the original values for the global state.
		$this->backup_globals();

		return function () use ( $global, $original ) {
			if ( is_null( $original ) ) {
				unset( $GLOBALS[ $global ] );
			} else {
				$GLOBALS[ $global ] = $original;
			}

			$this->restore_globals();
		};
	}

	/**
	 * Returns an array of shared preparations for the check.
	 *
	 * @since 2.3.0
	 *
	 * @return array Returns a map of $class_name => $constructor_args pairs. If the class does not
	 *               need any constructor arguments, it would just be an empty array.
	 */
	public function get_shared_preparations() {
		$demo_posts = array_map(
			static function ( $post_type ) {
				return array(
					'post_title'   => "Demo {$post_type} post",
					'post_content' => 'Test content',
					'post_type'    => $post_type,
					'post_status'  => 'publish',
				);
			},
			$this->get_viewable_post_types()
		);

		return array(
			Demo_Posts_Creation_Preparation::class => array( $demo_posts ),
		);
	}

	/**
	 * Runs the check on the plugin and amends results.
	 *
	 * @since 2.3.0
	 *
	 * @param Check_Result $result The check results to amend and the plugin context.
	 */
	public function run( Check_Result $result ) {
		$this->run_for_urls(
			$this->get_urls(),
			function ( $url ) use ( $result ) {
				$this->check_url( $result, $url );
			}
		);
	}

	/**
	 * Gets the list of URLs to run this check for.
	 *
	 * @since 2.3.0
	 *
	 * @return array List of URL strings (either full URLs or paths).
	 *
	 * @throws Exception Thrown when a post type URL cannot be retrieved.
	 */
	protected function get_urls() {
		$urls = array( home_url() );

		foreach ( $this->get_viewable_post_types() as $post_type ) {
			$posts = get_posts(
				array(
					'posts_per_page' => 1,
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'inherit' ),
				)
			);

			if ( ! isset( $posts[0] ) ) {
				throw new Exception(
					sprintf(
						/* translators: %s: The Post Type name. */
						__( 'Unable to retrieve post URL for post type: %s', 'plugin-check' ),
						$post_type
					)
				);
			}

			$urls[] = get_permalink( $posts[0] );
		}

		return $urls;
	}

	/**
	 * Amends the given result by running the check for the given URL.
	 *
	 * @since 2.3.0
	 *
	 * @param Check_Result $result The check result to amend, including the plugin context to check.
	 * @param string       $url    URL to run the check for.
	 *
	 * @throws Exception Thrown when the check fails with a critical error (unrelated to any errors detected as part of
	 *                   the check).
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	protected function check_url( Check_Result $result, $url ) {
		// Reset the registry instance.
		unset( $GLOBALS[ $this->get_registry_global() ] );

		// Run the 'wp_enqueue_scripts' action, wrapped in an output buffer in case of any callbacks printing assets
		// directly. This is discouraged, but some plugins or themes are still doing it.
		ob_start();
		wp_enqueue_scripts();
		$this->print_items();
		ob_get_clean();

		$registry    = $this->get_registry();
		$plugin_url  = $result->plugin()->url();
		$plugin_path = $result->plugin()->path();

		$plugin_assets = array();
		$measured      = array();
		$seen          = array();
		$total_size    = 0;

		foreach ( $registry->done as $handle ) {
			$asset = isset( $registry->registered[ $handle ] ) ? $registry->registered[ $handle ] : null;

			if ( ! $asset || ! $asset->src || strpos( $asset->src, $plugin_url ) !== 0 ) {
				continue;
			}

			$plugin_assets[ $handle ] = true;

			// Count the plugin's own asset and every dependency it pulls in (jQuery, shared vendor
			// libraries and so on). Those load because of the plugin, so they add to the page weight
			// even when they are served from outside the plugin directory.
			foreach ( $this->get_handle_with_dependencies( $handle, $registry, $seen ) as $dep_handle ) {
				if ( isset( $measured[ $dep_handle ] ) ) {
					continue;
				}

				$dep_asset = $registry->registered[ $dep_handle ];
				$dep_path  = $this->get_path_from_src( $dep_asset->src, $plugin_url, $plugin_path );

				// The file itself may be unmeasurable (e.g. a CDN-hosted dependency), but any inline
				// before/after code attached to the handle is still printed, so count it regardless.
				$dep_size = ( $dep_path ? $this->get_file_size( $dep_path ) : 0 ) + $this->get_inline_size( $dep_asset );

				$measured[ $dep_handle ] = array(
					'path' => $dep_path,
					'size' => $dep_size,
				);
				$total_size             += $dep_size;
			}
		}

		if ( $total_size > $this->threshold_size ) {
			// Report the plugin's own assets and their dependencies separately, so the author can see
			// how much weight comes from the files they control versus what their dependencies pull in.
			$plugin_size = 0;
			foreach ( array_keys( $plugin_assets ) as $handle ) {
				if ( isset( $measured[ $handle ] ) ) {
					$plugin_size += $measured[ $handle ]['size'];
				}
			}
			$dependency_size = $total_size - $plugin_size;

			foreach ( array_keys( $plugin_assets ) as $handle ) {
				// Only surface warnings for the plugin's own files; dependencies are counted toward
				// the total but are not something the plugin author edits directly.
				if ( empty( $measured[ $handle ]['path'] ) ) {
					continue;
				}

				$message = $this->get_size_warning_message(
					$measured[ $handle ]['size'],
					$url,
					$plugin_size,
					$dependency_size,
					$total_size
				);

				$this->add_result_warning_for_file(
					$result,
					$message,
					$this->get_warning_code(),
					$measured[ $handle ]['path']
				);
			}
		}
	}

	/**
	 * Returns a handle together with its dependencies, resolved recursively and de-duplicated.
	 *
	 * @since 2.3.0
	 *
	 * @param string             $handle   Handle to start from.
	 * @param \WP_Dependencies   $registry The dependencies registry.
	 * @param array<string,bool> $seen     Handles already collected, passed by reference to de-duplicate.
	 * @return string[] The handle followed by every dependency handle, each appearing once.
	 */
	protected function get_handle_with_dependencies( $handle, $registry, array &$seen ) {
		if ( isset( $seen[ $handle ] ) || ! isset( $registry->registered[ $handle ] ) ) {
			return array();
		}

		$seen[ $handle ] = true;
		$handles         = array( $handle );

		foreach ( $registry->registered[ $handle ]->deps as $dep ) {
			$handles = array_merge( $handles, $this->get_handle_with_dependencies( $dep, $registry, $seen ) );
		}

		return $handles;
	}

	/**
	 * Resolves an asset src to a local file path, or false when it can't be measured.
	 *
	 * Handles the plugin's own assets as well as dependencies served from elsewhere on the site
	 * (core assets under wp-includes, other plugins, the uploads or content directories). Assets
	 * served from another host, such as a CDN, return false since their size can't be read locally.
	 *
	 * @since 2.3.0
	 *
	 * @param string $src         The asset src.
	 * @param string $plugin_url  The plugin's base URL.
	 * @param string $plugin_path The plugin's base path.
	 * @return string|false The local file path, or false if it can't be resolved to a readable file.
	 */
	protected function get_path_from_src( $src, $plugin_url, $plugin_path ) {
		if ( ! $src ) {
			return false;
		}

		// The plugin's own assets map directly, which also handles symlinked or mu-plugin locations.
		if ( strpos( $src, $plugin_url ) === 0 ) {
			$path = strtok( str_replace( $plugin_url, $plugin_path, $src ), '?' );

			return ( $path && file_exists( $path ) ) ? $path : false;
		}

		$src = strtok( $src, '?' );

		// A protocol-relative src (//host/path) just needs a scheme to become comparable; the root
		// matching below normalizes schemes anyway, so the specific one here does not matter.
		if ( strpos( $src, '//' ) === 0 ) {
			$src = 'https:' . $src;
		}

		// Core registers its assets with a root-relative src, e.g. /wp-includes/js/jquery/jquery.min.js.
		if ( strpos( $src, '/' ) === 0 ) {
			$src = site_url( $src );
		}

		return $this->get_local_path_from_roots( $src );
	}

	/**
	 * Maps a fully-qualified local URL to a readable filesystem path, or false when
	 * it maps to no known local root (e.g. an asset served from another host).
	 *
	 * @since 2.3.0
	 *
	 * @param string $src Fully-qualified asset URL (query string already stripped).
	 * @return string|false The local file path, or false if it can't be resolved to a readable file.
	 */
	protected function get_local_path_from_roots( $src ) {
		// Map known local URL roots to their filesystem paths, most specific first.
		$roots = array(
			array( plugins_url(), WP_PLUGIN_DIR ),
			array( content_url(), WP_CONTENT_DIR ),
			array( includes_url(), ABSPATH . 'wp-includes' ),
			array( site_url(), untrailingslashit( ABSPATH ) ),
		);

		// Compare on a single scheme so a dependency served over https still matches an http URL root
		// (or vice versa). The host and path still have to match for the prefix check to succeed.
		$src = set_url_scheme( $src, 'https' );

		foreach ( $roots as $root ) {
			list( $url_root, $dir_root ) = $root;

			if ( ! $url_root ) {
				continue;
			}

			// Trailing slashes keep a root from also matching a sibling, e.g. content_url() must not
			// match https://example.com/wp-content-cache/.
			$url_root = trailingslashit( set_url_scheme( $url_root, 'https' ) );
			$dir_root = trailingslashit( $dir_root );

			if ( strpos( $src, $url_root ) !== 0 ) {
				continue;
			}

			$path = wp_normalize_path( $dir_root . substr( $src, strlen( $url_root ) ) );

			if ( file_exists( $path ) && is_readable( $path ) ) {
				return $path;
			}

			// Overlapping roots mean a later one (e.g. site_url()) can still resolve the file, so keep
			// looking rather than giving up on the first prefix match.
		}

		return false;
	}

	/**
	 * Returns the byte size of a file, treating an unreadable file as zero.
	 *
	 * @since 2.3.0
	 *
	 * @param string $path Absolute file path.
	 * @return int Size in bytes.
	 */
	protected function get_file_size( $path ) {
		return wp_filesize( $path );
	}

	/**
	 * Returns the combined byte size of an asset's inline before/after additions.
	 *
	 * @since 2.3.0
	 *
	 * @param object $asset The registered asset object.
	 * @return int Size in bytes.
	 */
	protected function get_inline_size( $asset ) {
		$size = 0;

		foreach ( array( 'before', 'after' ) as $position ) {
			if ( empty( $asset->extra[ $position ] ) ) {
				continue;
			}

			foreach ( $asset->extra[ $position ] as $extra ) {
				$size += is_string( $extra ) ? mb_strlen( $extra, '8bit' ) : 0;
			}
		}

		return $size;
	}

	/**
	 * Returns an array of viewable post types.
	 *
	 * @since 2.3.0
	 *
	 * @return array Array of viewable post type slugs.
	 */
	private function get_viewable_post_types() {
		if ( ! is_array( $this->viewable_post_types ) ) {
			$this->viewable_post_types = array_filter( get_post_types(), 'is_post_type_viewable' );
		}

		return $this->viewable_post_types;
	}

	/**
	 * Gets the documentation URL for the check.
	 *
	 * Every check must have a URL with further information about the check.
	 *
	 * @since 2.3.0
	 *
	 * @return string The documentation URL.
	 */
	public function get_documentation_url(): string {
		return __( 'https://developer.wordpress.org/plugins/', 'plugin-check' );
	}
}
