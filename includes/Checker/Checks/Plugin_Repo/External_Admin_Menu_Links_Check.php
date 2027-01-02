<?php
/**
 * Class External_Admin_Menu_Links_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks\Plugin_Repo;

use Exception;
use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Abstract_File_Check;
use WordPress\Plugin_Check\Traits\Amend_Check_Result;
use WordPress\Plugin_Check\Traits\Stable_Check;

/**
 * Check to detect external URLs used in WordPress admin menu functions.
 *
 * This check detects when plugins use external URLs (starting with http://, https://, or //)
 * as the menu slug parameter in WordPress admin menu functions. This practice violates
 * WordPress.org Plugin Directory Guideline #11 which prohibits hijacking the admin experience.
 *
 * @since 1.9.0
 */
class External_Admin_Menu_Links_Check extends Abstract_File_Check {

	use Amend_Check_Result;
	use Stable_Check;

	/**
	 * List of top-level admin menu functions to check.
	 *
	 * Only add_menu_page is checked as it adds to the top-level admin menu.
	 * External URLs in submenus (add_submenu_page, add_options_page, etc.) are
	 * acceptable for documentation, support links, and other resources.
	 *
	 * @since 1.9.0
	 * @var array
	 */
	protected $menu_functions = array(
		'add_menu_page',
	);

	/**
	 * Gets the categories for the check.
	 *
	 * Every check must have at least one category.
	 *
	 * @since 1.9.0
	 *
	 * @return array The categories for the check.
	 */
	public function get_categories() {
		return array( Check_Categories::CATEGORY_PLUGIN_REPO );
	}

	/**
	 * Amends the given result by running the check on the given list of files.
	 *
	 * @since 1.9.0
	 *
	 * @param Check_Result $result The check result to amend, including the plugin context to check.
	 * @param array        $files  List of absolute file paths.
	 *
	 * @throws Exception Thrown when the check fails with a critical error (unrelated to any errors detected as part of
	 *                   the check).
	 */
	protected function check_files( Check_Result $result, array $files ) {
		$php_files = self::filter_files_by_extension( $files, 'php' );

		$this->look_for_external_menu_links( $result, $php_files );
	}

	/**
	 * Looks for external URLs in admin menu functions and amends the given result with an error if found.
	 *
	 * @since 1.9.0
	 *
	 * @param Check_Result $result    The check result to amend, including the plugin context to check.
	 * @param array        $php_files List of absolute PHP file paths.
	 */
	protected function look_for_external_menu_links( Check_Result $result, array $php_files ) {
		foreach ( $php_files as $file ) {
			foreach ( $this->find_external_menu_links( $file ) as $link ) {
				$this->add_result_error_for_file(
					$result,
					__(
						'<strong>External URL used in top-level admin menu.</strong><br>Plugins should not use add_menu_page() for external links as it disrupts the WordPress navigation experience.',
						'plugin-check'
					),
					'external_admin_menu_link',
					$file,
					$link['line'],
					$link['column'],
					'https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#11-plugins-should-not-hijack-the-admin',
					7
				);
			}
		}
	}

	/**
	 * Finds menu function calls with an external URL as the 4th argument in a PHP file.
	 *
	 * The file is tokenized, so calls that only appear in comments or strings are ignored.
	 *
	 * @since 2.3.0
	 *
	 * @param string $file Absolute file path.
	 * @return array<int, array{line: int, column: int}> Positions of the calls.
	 */
	private function find_external_menu_links( string $file ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = (string) file_get_contents( $file );
		$links    = array();

		// Avoid tokenizing files that do not mention any of the functions.
		if ( ! preg_match( '/' . implode( '|', $this->menu_functions ) . '/i', $contents ) ) {
			return $links;
		}

		$tokens = $this->get_significant_tokens( $contents );

		foreach ( $tokens as $index => $token ) {
			if ( ! $this->is_menu_function_name( $token ) || ! isset( $tokens[ $index + 1 ] ) || '(' !== $tokens[ $index + 1 ]['text'] ) {
				continue;
			}

			// Look for an external URL (http://, https://, or //) at the start of the 4th argument.
			if ( ! preg_match( '/^[\'"](?:https?:)?\/\/[^\'"]/i', $this->get_argument( $tokens, $index + 1, 4 ) ) ) {
				continue;
			}

			$before  = substr( $contents, 0, $token['offset'] );
			$links[] = array(
				'line'   => substr_count( $before, "\n" ) + 1,
				'column' => strlen( $before ) - (int) strrpos( "\n" . $before, "\n" ) + 1,
			);
		}

		return $links;
	}

	/**
	 * Tokenizes PHP code and removes whitespace and comments.
	 *
	 * @since 2.3.0
	 *
	 * @param string $contents PHP code.
	 * @return array<int, array{id: int|null, text: string, offset: int}> List of tokens. The ID is null for
	 *                                                                    single characters such as brackets.
	 */
	private function get_significant_tokens( string $contents ): array {
		$tokens = array();
		$offset = 0;

		foreach ( token_get_all( $contents ) as $token ) {
			$id   = is_array( $token ) ? $token[0] : null;
			$text = is_array( $token ) ? $token[1] : $token;

			if ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = array(
					'id'     => $id,
					'text'   => $text,
					'offset' => $offset,
				);
			}

			$offset += strlen( $text );
		}

		return $tokens;
	}

	/**
	 * Checks whether a token is the name of one of the menu functions.
	 *
	 * On PHP 8.0+, a name with a leading backslash is a single T_NAME_FULLY_QUALIFIED token.
	 *
	 * @since 2.3.0
	 *
	 * @param array $token Token from get_significant_tokens().
	 * @return bool
	 */
	private function is_menu_function_name( array $token ): bool {
		$is_name = T_STRING === $token['id']
			|| ( defined( 'T_NAME_FULLY_QUALIFIED' ) && constant( 'T_NAME_FULLY_QUALIFIED' ) === $token['id'] );

		return $is_name && in_array( strtolower( ltrim( $token['text'], '\\' ) ), $this->menu_functions, true );
	}

	/**
	 * Gets the code of a single argument of a function call, without whitespace and comments.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens     Tokens from get_significant_tokens().
	 * @param int   $open_index Index of the opening parenthesis of the call.
	 * @param int   $position   Position of the argument, starting at 1.
	 * @return string The argument, or an empty string if the call has fewer arguments.
	 */
	private function get_argument( array $tokens, int $open_index, int $position ): string {
		$argument = '';
		$current  = 1;
		$depth    = 0;
		$count    = count( $tokens );

		for ( $index = $open_index + 1; $index < $count; $index++ ) {
			$text = $tokens[ $index ]['text'];

			// Opening braces inside double-quoted strings have an ID, their closing braces do not.
			$is_syntax = null === $tokens[ $index ]['id'] || in_array( $tokens[ $index ]['id'], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true );

			if ( $is_syntax && 0 === $depth && in_array( $text, array( ',', ')' ), true ) ) {
				if ( ')' === $text || $current === $position ) {
					break;
				}
				++$current;
				continue;
			}

			if ( $is_syntax && in_array( $text, array( '(', '[', '{', '${' ), true ) ) {
				++$depth;
			} elseif ( $is_syntax && in_array( $text, array( ')', ']', '}' ), true ) ) {
				--$depth;
			}

			if ( $current === $position ) {
				$argument .= $text;
			}
		}

		return $argument;
	}

	/**
	 * Gets the description for the check.
	 *
	 * Every check must have a short description explaining what the check does.
	 *
	 * @since 1.9.0
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Detects external URLs used in top-level WordPress admin menu, which disrupts the expected user experience.', 'plugin-check' );
	}

	/**
	 * Gets the documentation URL for the check.
	 *
	 * Every check must have a URL with further information about the check.
	 *
	 * @since 1.9.0
	 *
	 * @return string The documentation URL.
	 */
	public function get_documentation_url(): string {
		return __( 'https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#11-plugins-should-not-hijack-the-admin', 'plugin-check' );
	}
}
