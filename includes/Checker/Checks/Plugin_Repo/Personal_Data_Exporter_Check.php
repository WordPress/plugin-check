<?php
/**
 * Class Personal_Data_Exporter_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks\Plugin_Repo;

use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Abstract_File_Check;
use WordPress\Plugin_Check\Traits\Amend_Check_Result;
use WordPress\Plugin_Check\Traits\Experimental_Check;

/**
 * Check to detect personal data handling without a registered exporter callback.
 *
 * Plugins that collect or store personal data are expected to register an
 * exporter callback via the `wp_privacy_personal_data_exporters` filter so
 * that WordPress's built-in Personal Data Export tool can include the plugin's
 * data in the generated ZIP.
 *
 * The check only reports data that can be linked to a user or an email address,
 * because that is how WordPress requests an export: meta with a personal looking
 * key, database tables with personal looking columns, extra profile fields, and
 * an eraser registered without an exporter.
 *
 * It is experimental for now. Opt in with `--include-experimental`.
 *
 * @since 2.3.0
 * @link https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/
 */
class Personal_Data_Exporter_Check extends Abstract_File_Check {

	use Amend_Check_Result;
	use Experimental_Check;

	/**
	 * Meta write functions: object type (empty means it is the first argument) and key argument position.
	 *
	 * @since 2.3.0
	 * @var array
	 */
	const META_FUNCTIONS = array(
		'add_user_meta'       => array( 'user', 1 ),
		'update_user_meta'    => array( 'user', 1 ),
		'update_user_option'  => array( 'user', 1 ),
		'add_comment_meta'    => array( 'comment', 1 ),
		'update_comment_meta' => array( 'comment', 1 ),
		'add_post_meta'       => array( 'post', 1 ),
		'update_post_meta'    => array( 'post', 1 ),
		'register_post_meta'  => array( 'post', 1 ),
		'add_metadata'        => array( '', 2 ),
		'update_metadata'     => array( '', 2 ),
		'register_meta'       => array( '', 1 ),
	);

	/**
	 * User and comment meta keys that look personal.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_KEY_PATTERN = '/e[_-]?mail|phone|first_?name|last_?name|(?<!ip_)(?<!ip)(?<!mac_)address|avatar|profile|billing|oauth/i';

	/**
	 * Post meta keys that look personal. Stricter, because post meta mostly describes content.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_POST_KEY_PATTERN = '/(?:^|[_-])(?:e[_-]?mail|phone)$/i';

	/**
	 * Keys that only store user interface state.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const UI_KEY_PATTERN = '/dismiss|notice|hidden|closed|collapsed|per_page|screen_(?:option|layout)|metabox|meta-box|columns|tour|welcome/i';

	/**
	 * Personal looking column definition inside a `CREATE TABLE` statement.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_COLUMN_PATTERN = '/(?:^|[(,\n])\s*`?(?:(?:\w+_)?(?:email|phone|first_name|last_name)|user_id)`?\s+(?:var)?(?:char|text|tinytext|mediumtext|longtext|int|bigint|mediumint|smallint)\b/i';

	/**
	 * Filter names that add data to a personal data export.
	 *
	 * @since 2.3.0
	 * @var string[]
	 */
	const EXPORTER_HOOKS = array(
		'wp_privacy_personal_data_exporters',
		'wp_privacy_additional_user_profile_data',
	);

	/**
	 * Bundled libraries and test directories that are not the plugin's own runtime code.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const SKIPPED_PATHS_PATTERN = '#^tests/|(?:^|/)(?:vendor|vendor_prefixed|vendor-prefixed|action-scheduler|freemius)/#i';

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
		return array( Check_Categories::CATEGORY_PLUGIN_REPO );
	}

	/**
	 * Amends the given result by running the check on the given list of files.
	 *
	 * @since 2.3.0
	 *
	 * @param Check_Result $result The check result to amend, including the plugin context to check.
	 * @param array        $files  List of absolute file paths.
	 */
	protected function check_files( Check_Result $result, array $files ) {
		$plugin_path = $result->plugin()->path();
		$sources     = array();

		foreach ( self::filter_files_by_extension( $files, 'php' ) as $file ) {
			$relative = str_replace( wp_normalize_path( $plugin_path ), '', wp_normalize_path( $file ) );
			if ( preg_match( self::SKIPPED_PATHS_PATTERN, $relative ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$sources[ $file ] = $this->get_significant_tokens( (string) file_get_contents( $file ) );
		}

		// Hook names can be passed through wrappers, loaders, constants or arrays, so any literal counts.
		$hooks = array();
		foreach ( $sources as $file => $tokens ) {
			foreach ( $tokens as $token ) {
				if ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
					$hooks[ substr( $token[1], 1, -1 ) ][] = array( $file, $token[2] );
				}
			}
		}

		if ( array_intersect_key( $hooks, array_flip( self::EXPORTER_HOOKS ) ) ) {
			return;
		}

		$constants         = $this->find_constants( $sources );
		$has_profile_field = isset( $hooks['show_user_profile'] ) || isset( $hooks['edit_user_profile'] );
		$matches           = array_merge(
			$hooks['wp_privacy_personal_data_erasers'] ?? array(),
			$hooks['user_contactmethods'] ?? array()
		);

		foreach ( $sources as $file => $tokens ) {
			$lines = array_merge(
				$this->find_personal_meta_writes( $tokens, $constants, $has_profile_field ),
				$this->find_personal_columns( $tokens )
			);

			foreach ( $lines as $line ) {
				$matches[] = array( $file, $line );
			}
		}

		foreach ( $matches as list( $file, $line ) ) {
			$this->add_result_warning_for_file(
				$result,
				__( 'This plugin may store personal data, but no personal data exporter was found. Register one via the <code>wp_privacy_personal_data_exporters</code> filter so that site administrators can fulfill data export requests.', 'plugin-check' ),
				'missing_personal_data_exporter',
				$file,
				$line,
				0,
				$this->get_documentation_url(),
				5
			);
		}
	}

	/**
	 * Tokenizes PHP source without whitespace and comments.
	 *
	 * @since 2.3.0
	 *
	 * @param string $source PHP source.
	 * @return array List of `array( int|string $id, string $text, int $line )`.
	 */
	private function get_significant_tokens( string $source ): array {
		$tokens = array();
		$line   = 1;

		foreach ( token_get_all( $source ) as $token ) {
			list( $id, $text ) = is_array( $token ) ? $token : array( $token, $token );

			if ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = array( $id, $text, $line );
			}

			$line += substr_count( $text, "\n" );
		}

		return $tokens;
	}

	/**
	 * Splits the expressions starting at the given index on top level commas.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $start  Index of the first token after the opening parenthesis or `=`.
	 * @return array List of expressions, each a list of tokens.
	 */
	private function get_expressions( array $tokens, int $start ): array {
		$expressions = array( array() );
		$depth       = 0;
		$count       = count( $tokens );

		for ( $i = $start; $i < $count; $i++ ) {
			$id = $tokens[ $i ][0];

			if ( 0 === $depth && ( ')' === $id || ';' === $id ) ) {
				break;
			}

			if ( 0 === $depth && ',' === $id ) {
				$expressions[] = array();
				continue;
			}

			if ( in_array( $id, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
			} elseif ( in_array( $id, array( ')', ']', '}' ), true ) ) {
				--$depth;
			}

			$expressions[ count( $expressions ) - 1 ][] = $tokens[ $i ];
		}

		return $expressions;
	}

	/**
	 * Collects `const` and `define()` values from all files.
	 *
	 * @since 2.3.0
	 *
	 * @param array $sources Significant tokens per file.
	 * @return array Expressions per constant name and declaring class.
	 */
	private function find_constants( array $sources ): array {
		$constants = array();

		foreach ( $sources as $tokens ) {
			$scopes = $this->get_class_scopes( $tokens );

			foreach ( $tokens as $i => $token ) {
				if ( T_CONST === $token[0] && isset( $tokens[ $i + 2 ] ) && '=' === $tokens[ $i + 2 ][0] ) {
					$constants[ $tokens[ $i + 1 ][1] ][ $scopes[ $i ] ][] = $this->get_expressions( $tokens, $i + 3 )[0];
				} elseif ( 'define' === strtolower( ltrim( $token[1], '\\' ) ) && isset( $tokens[ $i + 1 ] ) && '(' === $tokens[ $i + 1 ][0] ) {
					$args = $this->get_expressions( $tokens, $i + 2 );
					if ( isset( $args[1][0] ) && 1 === count( $args[0] ) && T_CONSTANT_ENCAPSED_STRING === $args[0][0][0] ) {
						$constants[ substr( $args[0][0][1], 1, -1 ) ][''][] = $args[1];
					}
				}
			}
		}

		return $constants;
	}

	/**
	 * Maps every token to the class, interface or trait it is inside of.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @return string[] Class name per token index, empty outside of a class.
	 */
	private function get_class_scopes( array $tokens ): array {
		$scopes      = array();
		$pending     = '';
		$class_name  = '';
		$class_depth = 0;
		$depth       = 0;

		foreach ( $tokens as $i => $token ) {
			if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT ), true ) && isset( $tokens[ $i + 1 ] ) && T_STRING === $tokens[ $i + 1 ][0] ) {
				$pending = $tokens[ $i + 1 ][1];
			} elseif ( in_array( $token[0], array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
				if ( '' !== $pending ) {
					$class_name  = $pending;
					$class_depth = $depth;
					$pending     = '';
				}
			} elseif ( '}' === $token[0] ) {
				if ( $depth === $class_depth ) {
					$class_name = '';
				}
				--$depth;
			}

			$scopes[ $i ] = $class_name;
		}

		return $scopes;
	}

	/**
	 * Resolves an expression made of string literals and constants.
	 *
	 * @since 2.3.0
	 *
	 * @param array  $expression List of tokens.
	 * @param array  $constants  Expressions per constant name and declaring class.
	 * @param string $class_name Class the expression is used in, for `self::` and `static::`.
	 * @param int    $depth      Current constant nesting level.
	 * @return string[] Possible values, empty if the expression can not be resolved.
	 */
	private function resolve_strings( array $expression, array $constants, string $class_name, int $depth = 0 ): array {
		$parts = array( array() );
		foreach ( $expression as $token ) {
			if ( '.' === $token[0] ) {
				$parts[] = array();
			} else {
				$parts[ count( $parts ) - 1 ][] = $token;
			}
		}

		$values = array( '' );
		foreach ( $parts as $part ) {
			if ( empty( $part ) || $depth > 3 ) {
				return array();
			}

			$last    = end( $part );
			$options = array();

			if ( 1 === count( $part ) && T_CONSTANT_ENCAPSED_STRING === $last[0] ) {
				$options[] = substr( $last[1], 1, -1 );
			} elseif ( 1 === count( $part ) || ( 3 === count( $part ) && T_DOUBLE_COLON === $part[1][0] ) ) {
				// A bare name is never a class constant.
				$owner = '';
				if ( 3 === count( $part ) ) {
					$segments = explode( '\\', $part[0][1] );
					$owner    = in_array( strtolower( $part[0][1] ), array( 'self', 'static' ), true ) ? $class_name : end( $segments );
				}

				$declared = $constants[ ltrim( $last[1], '\\' ) ] ?? array();
				if ( isset( $declared[ $owner ] ) ) {
					$declared = array( $owner => $declared[ $owner ] );
				} elseif ( '' === $owner ) {
					$declared = array();
				}

				// shortcut: namespaces are ignored, so classes with the same short name share their values.
				foreach ( $declared as $declaring_class => $values_of_class ) {
					foreach ( $values_of_class as $value ) {
						$options = array_merge( $options, $this->resolve_strings( $value, $constants, (string) $declaring_class, $depth + 1 ) );
					}
				}
			}

			$combined = array();
			foreach ( $values as $prefix ) {
				foreach ( $options as $option ) {
					$combined[] = $prefix . $option;
				}
			}
			$values = $combined;
		}

		return $values;
	}

	/**
	 * Returns the lines of meta writes that store personal data.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens            Significant tokens.
	 * @param array $constants         Expressions per constant name.
	 * @param bool  $has_profile_field Whether the plugin adds fields to the profile screen.
	 * @return int[] Line numbers.
	 */
	private function find_personal_meta_writes( array $tokens, array $constants, bool $has_profile_field ): array {
		$lines  = array();
		$scopes = $this->get_class_scopes( $tokens );

		foreach ( $tokens as $i => $token ) {
			$name = strtolower( ltrim( $token[1], '\\' ) );

			if ( ! isset( self::META_FUNCTIONS[ $name ] ) || ! $this->is_global_function_call( $tokens, $i ) ) {
				continue;
			}

			list( $type, $key_position ) = self::META_FUNCTIONS[ $name ];

			$args = $this->get_expressions( $tokens, $i + 2 );
			if ( '' === $type ) {
				$type = $this->resolve_strings( $args[0], $constants, $scopes[ $i ] )[0] ?? '';
			}

			if ( ! in_array( $type, array( 'user', 'comment', 'post' ), true ) || ! isset( $args[ $key_position ] ) ) {
				continue;
			}

			$pattern = 'post' === $type ? self::PERSONAL_POST_KEY_PATTERN : self::PERSONAL_KEY_PATTERN;
			$keys    = $this->resolve_strings( $args[ $key_position ], $constants, $scopes[ $i ] );

			if ( preg_grep( self::UI_KEY_PATTERN, $keys ) ) {
				continue;
			}

			if ( preg_grep( $pattern, $keys ) || ( $has_profile_field && 'user' === $type ) ) {
				$lines[] = $token[2];
			}
		}

		return $lines;
	}

	/**
	 * Returns the lines of personal looking columns in `CREATE TABLE` statements.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @return int[] Line numbers.
	 */
	private function find_personal_columns( array $tokens ): array {
		$lines    = array();
		$in_table = false;

		foreach ( $tokens as list( $id, $text, $line ) ) {
			if ( ';' === $id ) {
				$in_table = false;
				continue;
			}

			if ( T_CONSTANT_ENCAPSED_STRING === $id ) {
				$text = substr( $text, 1, -1 );
			} elseif ( T_ENCAPSED_AND_WHITESPACE !== $id ) {
				continue;
			}

			$in_table = $in_table || false !== stripos( $text, 'CREATE TABLE' );

			if ( $in_table && preg_match_all( self::PERSONAL_COLUMN_PATTERN, $text, $found, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $found[0] as list( $column, $offset ) ) {
					// The match can start on the line break before the column.
					$lines[] = $line + substr_count( substr( $text, 0, $offset + strlen( $column ) ), "\n" );
				}
			}
		}

		return $lines;
	}

	/**
	 * Checks whether the token at the given index is a call of a global function.
	 *
	 * Excludes method calls (`->method`, `?->method`), static calls (`Class::method`),
	 * declarations and namespaced calls (`\My\function`).
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $index  Current token index.
	 * @return bool
	 */
	private function is_global_function_call( array $tokens, int $index ): bool {
		if ( ! isset( $tokens[ $index + 1 ] ) || '(' !== $tokens[ $index + 1 ][0] ) {
			return false;
		}

		$previous = $tokens[ $index - 1 ][0] ?? null;
		$excluded = array( T_FUNCTION, T_NEW, T_OBJECT_OPERATOR, T_DOUBLE_COLON );

		// PHP 8.0+ only.
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$excluded[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
		}

		if ( T_NS_SEPARATOR === $previous ) {
			// PHP 7.4 splits `\My\function` into separate tokens.
			return ! in_array( $tokens[ $index - 2 ][0] ?? null, array( T_STRING, T_NAMESPACE ), true );
		}

		return ! in_array( $previous, $excluded, true );
	}

	/**
	 * Gets the description for the check.
	 *
	 * Every check must have a short description explaining what the check does.
	 *
	 * @since 2.3.0
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Detects plugins that may store personal data without registering a personal data exporter.', 'plugin-check' );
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
		return 'https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/';
	}
}
